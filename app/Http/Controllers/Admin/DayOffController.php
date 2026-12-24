<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\Appointment;
use App\Models\DayOff;
use App\Support\Rules;
use Illuminate\Http\Request;

class DayOffController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'mechanic_id' => 'nullable|integer|exists:mechanics,id',
            'starts_on' => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:'.today()->addYear()->toDateString(),
            'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on|before_or_equal:'.today()->addYear()->toDateString(),
            'reason' => 'nullable|string|max:100',
        ], ['ends_on.after_or_equal' => 'The last day cannot be before the first day.', 'before_or_equal' => 'Choose a day within the next year.'] + Rules::MESSAGES);

        $day = DayOff::create($data);
        AdminLog::record('Added '.$this->describe($day));

        $booked = Appointment::whereBetween('appointment_date', [$day->starts_on, $day->ends_on])
            ->when($day->mechanic_id, fn ($q, $id) => $q->where('mechanic_id', $id))->count();

        return back()->with('success', 'Day off saved. Customers can no longer book it.')
            ->with('error', $booked ? "Appointments already booked in those days: {$booked}. They are unchanged, so move or delete them." : null);
    }

    public function destroy($id)
    {
        $day = DayOff::findOrFail($id);
        $day->delete();
        AdminLog::record('Removed '.$this->describe($day));

        return back()->with('success', 'Day off removed. Customers can book it again.');
    }

    private function describe(DayOff $day): string
    {
        return ($day->mechanic_id ? "leave for {$day->mechanic->name}" : 'workshop closure')
            .", {$day->starts_on} to {$day->ends_on}";
    }
}
