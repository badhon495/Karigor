<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/** Pages for one booking. Viewing uses a signed link, which works without a login but cannot be guessed. Changing needs a login. */
class VisitController extends Controller
{
    private const CHANGES_A_DAY = 5;

    public function show(string $ids)
    {
        return view('visit.show', ['jobs' => $this->jobs($ids), 'ids' => $ids]);
    }

    public function calendar(string $ids)
    {
        $text = fn (string $v) => str_replace(["\r", "\n"], ['', '\n'], addcslashes($v, '\\;,'));
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Karigor//Booking//EN'];
        foreach ($this->jobs($ids) as $job) {
            $start = Carbon::parse($job->appointment_date)->setTime(Appointment::TIME_SLOTS[$job->time_slot] ?? 8, 0);
            array_push($lines, 'BEGIN:VEVENT',
                "UID:appointment-{$job->id}@karigor",
                'DTSTAMP:'.$job->updated_at->utc()->format('Ymd\THis\Z'),
                'DTSTART:'.$start->copy()->utc()->format('Ymd\THis\Z'),
                'DTEND:'.$start->copy()->addHours(2)->utc()->format('Ymd\THis\Z'),
                'SUMMARY:'.$text('Karigor: '.$job->mechanic->name),
                'DESCRIPTION:'.$text(trim($job->car_license.' '.$job->problem)),
                'LOCATION:'.$text('Plot 12, Tejgaon Industrial Area, Dhaka 1208'),
                'END:VEVENT');
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", array_map($this->fold(...), $lines))."\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="karigor.ics"',
        ]);
    }

    public function edit(Request $request, int $id)
    {
        $appointment = $this->movable($request, $id);
        [$date, $mechanics] = Appointment::bookableBoard($request->old('appointment_date', $request->query('date', $appointment->appointment_date)), $id);
        $pick = $request->old('pick', $request->query('pick'));

        return view('visit.change', [
            'appointment' => $appointment,
            'date' => $date,
            'mechanics' => $mechanics,
            'pick' => is_string($pick) ? $pick : Appointment::TIME_SLOTS[$appointment->time_slot].'-'.$appointment->mechanic_id,
        ]);
    }

    public function update(Request $request, int $id)
    {
        $appointment = $this->movable($request, $id);
        $data = $request->validate([
            'appointment_date' => Appointment::dateRules(),
            'pick' => ['required', 'string', 'regex:/^('.implode('|', Appointment::TIME_SLOTS).')-\d{1,9}$/'],
        ], ['pick.*' => 'Choose a time.'] + Appointment::dateMessages());

        [$hour, $mechanicId] = array_map(intval(...), explode('-', $data['pick']));
        $slot = array_search($hour, Appointment::TIME_SLOTS, true);
        validator(['pick' => $mechanicId], ['pick' => Rule::exists('mechanics', 'id')->where('is_active', true)],
            ['pick.exists' => 'One of those mechanics has stopped taking bookings. Choose another one.'])->validate();

        // Each change sends an email, and nobody has checked that the address belongs to this customer.
        if (RateLimiter::tooManyAttempts('changes-'.$id, self::CHANGES_A_DAY)) {
            return back()->withErrors(['pick' => 'This appointment was changed too many times today. Call the workshop to change it again.'])->withInput();
        }

        try {
            $error = Appointment::slotHasStarted($data['appointment_date'], $slot)
                ? $slot.' has already started. Choose a later time.'
                : $appointment->move($data['appointment_date'], $mechanicId, $slot, byCustomer: true);
        } catch (LockTimeoutException) {
            $error = 'Your change was not saved. Send it again in a moment.';
        }

        if (! $error && $appointment->wasChanged()) {
            RateLimiter::hit('changes-'.$id, 86400);
        }

        return $error
            ? back()->withErrors(['pick' => $error])->withInput()
            : redirect(Appointment::visitUrl(collect([$appointment])))->with('success', 'Appointment changed.');
    }

    private function movable(Request $request, int $id): Appointment
    {
        $appointment = $request->user()->allAppointments()->with('mechanic')->findOrFail($id);
        // Work has started, or the time has passed: only the workshop can change it now.
        abort_unless($appointment->isUpcoming(), 403);

        return $appointment;
    }

    private function jobs(string $ids): Collection
    {
        $jobs = Appointment::with('mechanic')->whereKey(explode(',', $ids))->chronological()->get();
        abort_if($jobs->isEmpty(), 404);

        return $jobs;
    }

    /** Calendar files allow 75 bytes a line. Longer lines continue after a space. */
    private function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73);
            $out .= $part."\r\n ";
            $line = substr($line, strlen($part));
        }

        return $out.$line;
    }
}
