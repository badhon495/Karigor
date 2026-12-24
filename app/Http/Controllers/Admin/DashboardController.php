<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminLog;
use App\Models\Appointment;
use App\Models\Block;
use App\Models\ContactIssue;
use App\Models\DayOff;
use App\Models\Mechanic;
use App\Support\Rules;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab', $request->hasAny(['q', 'when']) ? 'appointments' : 'day');
        $tab = is_string($tab) && isset(Admin::TABS[$tab]) ? $tab : 'day';

        // Each tab loads only its own data.
        $data = match ($tab) {
            'day' => $this->day($request),
            'appointments' => $this->appointments($request),
            'issues' => ['issues' => ContactIssue::orderByRaw('resolved_at is not null')
                ->latest()->latest('id')->simplePaginate(25)->withQueryString()],
            'mechanics' => ['mechanics' => Mechanic::withExists('appointments')->orderByDesc('is_active')->orderBy('name')->get()],
            'days-off' => [
                'daysOff' => DayOff::with('mechanic')->where('ends_on', '>=', today()->toDateString())->orderBy('starts_on')->get(),
                'mechanics' => Mechanic::orderBy('name')->get(),
            ],
            'blocked' => ['blocks' => Block::active()->latest('id')->get()],
            'log' => ['log' => AdminLog::latest('id')->simplePaginate(50)->withQueryString()],
            'admins' => ['admins' => Admin::orderBy('name')->get()],
        };

        return view('admin.dashboard', ['tab' => $tab, 'tabs' => Admin::TABS] + $data);
    }

    private function day(Request $request): array
    {
        $date = $request->query('date');
        $date = validator(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->passes() ? $date : today()->toDateString();
        $jobs = Appointment::where('appointment_date', $date)->get()->groupBy('mechanic_id');
        $mechanics = Mechanic::orderBy('name')->get();
        $off = DayOff::covering($date)->get();

        return [
            'date' => $date,
            'jobs' => $jobs,
            'mechanics' => $mechanics,
            // A paused mechanic still has to do the jobs already booked.
            'rows' => $mechanics->filter(fn ($m) => $m->is_active || $jobs->has($m->id)),
            'closure' => $off->firstWhere('mechanic_id', null),
            'off' => $off->pluck('mechanic_id'),
        ];
    }

    private function appointments(Request $request): array
    {
        $search = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 100)) : '';
        $past = $request->query('when') === 'past';
        $query = Appointment::with('mechanic');

        if ($search !== '') {
            // Any spacing or dashes match. Digits count as a phone number only when nothing else was typed.
            $words = '%'.preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '%', $search).'%';
            $phone = preg_match('/^[\d\s+()-]*\d[\d\s+()-]*$/', $search) ? Appointment::normalizePhone($search) : '';
            $query->where(fn ($q) => $q
                ->whereLike('name', $words)
                ->orWhereLike('car_license', $words)
                // Also when the search and the stored licence are spaced differently.
                ->when(str_replace('%', '', $words), fn ($q, $plain) => $q->orWhereLike(DB::raw("replace(replace(replace(replace(car_license, ' ', ''), '-', ''), '.', ''), '/', '')"), "%{$plain}%"))
                ->when($phone !== '', fn ($q) => $q->orWhereLike('phone', "%{$phone}%"))
            )->chronological('desc');
        } elseif ($past) {
            $query->where('appointment_date', '<', today()->toDateString())->chronological('desc');
        } else {
            $query->where('appointment_date', '>=', today()->toDateString())->chronological();
        }

        return [
            'appointments' => $query->simplePaginate(25)->withQueryString(),
            'mechanics' => Mechanic::orderBy('name')->get(),
            'search' => $search,
            'past' => $past,
        ];
    }

    public function resolveIssue(Request $request, $id)
    {
        $resolved = $request->validate(['resolved' => 'required|boolean'])['resolved'];
        $issue = ContactIssue::findOrFail($id);
        $issue->update(['resolved_at' => $resolved ? now() : null]);
        AdminLog::record(($resolved ? 'Resolved' : 'Reopened')." the issue from {$issue->user_name}");

        return back()->with('success', $resolved ? 'Issue marked as resolved.' : 'Issue reopened.');
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'appointment_date' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:'.today()->addYear()->toDateString(),
            'mechanic_id' => 'required|integer|exists:mechanics,id',
            'time_slot' => ['required', Rule::in(array_keys(Appointment::TIME_SLOTS))],
        ], ['appointment_date.*' => 'Choose a date within the next year.']);

        $appointment = Appointment::findOrFail($id);

        $before = $this->describe($appointment);

        try {
            $error = $appointment->move($validated['appointment_date'], (int) $validated['mechanic_id'], $validated['time_slot']);
        } catch (LockTimeoutException) {
            $error = 'Someone else is changing that day. Save again in a moment.';
        }

        if (! $error && $appointment->wasChanged()) {
            AdminLog::record("Moved {$before} to {$this->when($appointment)}");
        }

        return $error
            ? back()->with('error', $error)
            : back()->with('success', 'Appointment updated.');
    }

    public function updateJob(Request $request, $id)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Appointment::STATUSES))],
            'work_done' => 'nullable|string|max:500',
            'price' => 'nullable|integer|min:0|max:10000000',
        ], ['price.*' => 'Enter the charge in whole taka, for example 1500.'] + Rules::MESSAGES);

        $job = Appointment::findOrFail($id);
        $job->update($data);
        if ($job->wasChanged()) {
            AdminLog::record('Set '.$this->describe($job).' to '.Appointment::STATUSES[$job->status]
                .($job->price === null ? '' : ", charge BDT {$job->price}"));
        }
        if ($job->wasChanged('status') && $job->status === 'ready') {
            Appointment::emailCustomers(collect([$job]), 'ready');
        }

        return back()->with('success', "Job for {$job->name} saved.");
    }

    /** Opens the customer's own visit page, which is also the invoice. */
    public function visit($id)
    {
        $job = Appointment::findOrFail($id);

        return redirect(Appointment::visitUrl(Appointment::where('appointment_date', $job->appointment_date)
            ->get()->filter(fn ($a) => $a->is($job) || $a->hasLicense($job->car_license))->take(8)));
    }

    public function car($id)
    {
        $job = Appointment::findOrFail($id);

        return view('admin.car', ['job' => $job, 'history' => $job->carHistory()]);
    }

    private function describe(Appointment $a): string
    {
        return "{$a->name}'s appointment ({$this->when($a)})";
    }

    private function when(Appointment $a): string
    {
        return date('j M Y', strtotime($a->appointment_date)).", {$a->time_slot}, {$a->mechanic->name}";
    }

    public function delete($id)
    {
        $appointment = Appointment::findOrFail($id);
        $appointment->delete();
        AdminLog::record('Deleted '.$this->describe($appointment));
        if ($appointment->isUpcoming()) {
            Appointment::emailCustomers(collect([$appointment]), 'cancelled');
        }

        return back()->with('success', 'Appointment deleted.');
    }
}
