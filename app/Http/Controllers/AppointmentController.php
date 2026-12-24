<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\Appointment;
use App\Models\Block;
use App\Models\DayOff;
use App\Models\Mechanic;
use App\Models\MechanicPhoto;
use App\Support\Rules;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    public function landing()
    {
        [$date, $mechanics] = Appointment::bookableBoard(null);

        return view('landing', compact('date', 'mechanics'));
    }

    public function create(Request $request)
    {
        [$date, $mechanics] = Appointment::bookableBoard($request->old('appointment_date', $request->query('date')));

        // Slot start hour => mechanic id. After a failed booking the form's own choices win over the link.
        $chosen = $request->session()->hasOldInput() ? $request->old('slots') : $request->query('slots');

        return view('appointment.create', [
            'date' => $date,
            'mechanics' => $mechanics,
            'known' => $request->user()?->knownDetails(),
            'needs' => $this->needs($request, $mechanics),
            'chosen' => array_filter(is_array($chosen) ? $chosen : [], is_scalar(...)),
        ]);
    }

    public function availableMechanics(Request $request)
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);

        return Mechanic::board($request->query('date') ?? today()->toDateString())->map(fn ($m) => [
            'id' => $m->id,
            'name' => $m->name,
            'specialty' => $m->specialty ?? 'General',
            'experience' => $m->experience ?? 'N/A',
            'slots_left' => count($m->open_slots),
            'available_slots' => $m->open_slots,
            'booked_slots' => $m->booked_slots,
            'is_off' => $m->is_off,
        ]);
    }

    public function store(Request $request)
    {
        $hours = implode(',', Appointment::TIME_SLOTS);
        $validated = $request->validate([
            'name' => Rules::NAME,
            'address' => Rules::ADDRESS,
            'phone' => Rules::PHONE,
            'email' => 'nullable|'.Rules::EMAIL,
            'appointment_date' => Appointment::dateRules(),
            // Keyed by start hour, so one booking cannot hold two mechanics at the same time.
            'slots' => ['required', 'array:'.$hours],
            'slots.*' => ['required', 'integer', Rule::exists('mechanics', 'id')->where('is_active', true)],
            'problems' => ['nullable', 'array:'.$hours],
            'problems.*' => 'nullable|string|max:500',
        ] + Rules::CAR, [
            'slots.*.exists' => 'One of those mechanics has stopped taking bookings. Choose another one.',
            'problems.*.max' => 'Keep this under 500 characters.',
            'slots.*' => 'Choose at least one time.',
            'slots.*.*' => 'Choose at least one time.',
        ] + Appointment::dateMessages() + Rules::MESSAGES);

        // Staff book for customers who call, so the limits do not apply to them.
        $staff = Admin::current() !== null;
        $source = $staff ? null : Block::connection($request);
        if (! $staff && Block::covers(Appointment::normalizePhone($validated['phone']), $source)) {
            return back()->withErrors(['limit' => 'This booking cannot be made online. Call the workshop instead.'])->withInput();
        }

        // Counted before saving, so bookings sent at the same moment cannot slip past. Given back below if it fails.
        $counter = 'bookings-'.$source;
        if ($source && RateLimiter::hit($counter, 86400) > Appointment::MAX_PER_CONNECTION) {
            RateLimiter::decrement($counter, 86400);

            return back()->withErrors(['limit' => 'Too many bookings from this internet connection today. Try again tomorrow, or call the workshop.'])->withInput();
        }

        $details = Arr::except($validated, ['slots', 'problems']) + ['user_id' => $request->user()?->id, 'source' => $source];
        $wanted = collect(Appointment::TIME_SLOTS)
            ->filter(fn ($hour) => isset($validated['slots'][$hour]))
            ->map(fn ($hour) => [
                'mechanic_id' => (int) $validated['slots'][$hour],
                'problem' => $validated['problems'][$hour] ?? null,
            ]);

        try {
            $result = Appointment::lockPhone($details['phone'], fn () => Appointment::lockDay($details['appointment_date'], function () use ($details, $wanted, $staff) {
                // Taken in id order, so two bookings cannot wait on each other.
                $mechanics = Mechanic::whereKey($wanted->pluck('mechanic_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                // Every slot must pass before any is saved: a visit is booked whole or not at all.
                return $this->bookingErrors($details, $wanted, $mechanics, $staff)
                    ?: $wanted->map(fn ($job, $slot) => Appointment::create($details + $job + ['time_slot' => $slot]))->values();
            }));
        } catch (\Throwable $e) {
            // The outer message repeats the whole query, with the customer's name, phone and address.
            Log::error('Error saving appointment', ['error' => ($e->getPrevious() ?? $e)->getMessage()]);
            $result = ['database' => 'Your booking was not saved. Send it again in a moment.'];
        }

        if (is_array($result)) {
            if ($source) {
                RateLimiter::decrement($counter, 86400);
            }

            return back()->withErrors($result)->withInput();
        }

        Appointment::emailCustomers($result, 'booked');

        return redirect(Appointment::visitUrl($result))->with('booked', true);
    }

    public function photo(int $id)
    {
        $photo = MechanicPhoto::findOrFail($id);

        return response(base64_decode($photo->data), 200, [
            'Content-Type' => $photo->type,
            'X-Content-Type-Options' => 'nosniff',
            // Private, because the response carries this visitor's session cookie.
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    /** Services the visitor asked for, from the form or a link on the home page. */
    private function needs(Request $request, Collection $mechanics): array
    {
        // After a failed booking the form's own ticks win over the link, also when nothing is ticked any more.
        $needs = $request->session()->hasOldInput() ? $request->old('need') : $request->query('need');

        return array_values(array_intersect(array_keys(Mechanic::offered($mechanics)), array_filter((array) $needs, is_string(...))));
    }

    private function bookingErrors(array $details, Collection $wanted, Collection $mechanics, bool $staff): array
    {
        $date = $details['appointment_date'];

        $already = Appointment::toCome()->where('phone', Appointment::normalizePhone($details['phone']))->count();
        if (! $staff && $already + $wanted->count() > Appointment::MAX_PER_PHONE) {
            return ['limit' => 'One phone number can hold '.Appointment::MAX_PER_PHONE.' upcoming appointments. Call the workshop to book more.'];
        }

        if (DayOff::closure($date)) {
            return ['slots' => 'The workshop is closed that day. Choose another date.'];
        }

        $problems = $wanted->map(fn ($job, $slot) => match (true) {
            Appointment::slotHasStarted($date, $slot) => $slot.' has already started. Choose a later time.',
            DayOff::covers($date, $job['mechanic_id']) => $mechanics[$job['mechanic_id']]->name.' is not working that day. Choose another mechanic.',
            Appointment::conflict($job['mechanic_id'], $date, $slot) !== null => $slot.' with '.$mechanics[$job['mechanic_id']]->name.' was just taken. Choose another mechanic or time.',
            Appointment::carIsBusy($date, $slot, $details['car_license'], $details['car_engine']) => 'This car already has an appointment at '.$slot.' that day. Choose another time.',
            default => null,
        })->filter()->values()->all();

        return $problems ? ['slots' => $problems] : [];
    }
}
