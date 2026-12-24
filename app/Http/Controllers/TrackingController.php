<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class TrackingController extends Controller
{
    private const MESSAGES = [
        'required_without' => 'Enter your phone number or your car licence number.',
        'phone.regex' => 'Enter a phone number, for example 01712 345678.',
        'car_license.regex' => 'Enter the licence number, for example DHAKA METRO-GA-11-1200.',
        'to.after_or_equal' => 'The last date cannot be before the first date.',
        'after_or_equal' => 'Choose a date from the year 2000 on.',
        'before_or_equal' => 'Choose a date within the next year.',
        'date_format' => 'Choose a date.',
    ];

    /** One detail finds appointments. Only both together show everything, because anyone can read a licence plate. */
    public function search(Request $request)
    {
        $dates = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.today()->addYear()->toDateString()];
        $request->validate([
            'phone' => 'nullable|required_without:car_license|string|max:30|regex:/\d/',
            'car_license' => 'nullable|string|max:191|regex:/[A-Za-z0-9]/',
            'from' => $dates,
            'to' => [...$dates, ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ], self::MESSAGES);

        return view('track.index', [
            'appointments' => $this->find($request),
            'proven' => $request->filled('phone') && $request->filled('car_license'),
        ]);
    }

    /** Everything that was filled in must match. */
    private function find(Request $request): Collection
    {
        $license = $request->input('car_license');

        return Appointment::with('mechanic')
            ->when($request->input('phone'), fn (Builder $q, $phone) => $q->where('phone', Appointment::normalizePhone($phone)))
            ->when($license, fn (Builder $q) => $q->likeLicense($license))
            ->when($request->input('from'), fn (Builder $q, $from) => $q->where('appointment_date', '>=', $from))
            ->when($request->input('to'), fn (Builder $q, $to) => $q->where('appointment_date', '<=', $to))
            ->chronological('desc')->limit(200)->get()
            ->when($license, fn ($found) => $found->filter->hasLicense($license))
            ->take(50)->values();
    }
}
