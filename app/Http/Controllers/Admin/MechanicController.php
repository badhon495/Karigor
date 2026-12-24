<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\Appointment;
use App\Models\Mechanic;
use App\Models\Specialty;
use App\Support\Rules;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class MechanicController extends Controller
{
    private const RULES = [
        'name' => Rules::NAME,
        'specialty' => 'required|string|min:2|max:60',
        'new_specialty' => ['exclude_unless:specialty,new', 'required', 'string', 'min:2', 'max:60', 'not_in:new', 'regex:/[A-Za-z]/'],
        'new_description' => 'exclude_unless:specialty,new|nullable|string|min:5|max:120',
        'experience' => 'required|integer|min:0|max:80',
        'photo' => 'nullable|image|mimes:jpg,png,webp|max:1024',
        'remove_photo' => 'nullable|boolean',
    ];

    public function edit($id)
    {
        return view('admin.mechanic', ['mechanic' => Mechanic::with('photo:mechanic_id,updated_at')->findOrFail($id)]);
    }

    public function save(Request $request, $id)
    {
        $mechanic = Mechanic::findOrFail($id);
        $mechanic->update($this->details($request));

        if ($request->hasFile('photo')) {
            $this->savePhoto($request, $mechanic);
        } elseif ($request->boolean('remove_photo')) {
            $mechanic->photo()->delete();
        }
        AdminLog::record("Edited mechanic {$mechanic->name}");

        return redirect('/admin/dashboard?tab=mechanics')->with('success', "{$mechanic->name} saved.");
    }

    public function store(Request $request)
    {
        $details = $this->details($request);
        $mechanic = DB::transaction(function () use ($request, $details) {
            $mechanic = Mechanic::create($details);
            if ($request->hasFile('photo')) {
                $this->savePhoto($request, $mechanic);
            }

            return $mechanic;
        });
        AdminLog::record("Added mechanic {$mechanic->name}");

        return back()->with('success', 'Mechanic added.');
    }

    public function update(Request $request, $id)
    {
        $active = $request->validate(['is_active' => 'required|boolean'])['is_active'];
        $mechanic = Mechanic::findOrFail($id);
        $mechanic->update(['is_active' => $active]);
        AdminLog::record(($mechanic->is_active ? 'Allowed' : 'Stopped')." bookings for {$mechanic->name}");

        return back()->with('success', $mechanic->is_active
            ? "{$mechanic->name} is taking bookings again."
            : "{$mechanic->name} no longer appears to customers. Existing appointments are unchanged.");
    }

    public function destroy($id)
    {
        if (Appointment::where('mechanic_id', $id)->exists()) {
            return back()->with('error', 'This mechanic still has appointments. Stop bookings instead, or move the appointments first.');
        }

        $mechanic = Mechanic::findOrFail($id);
        $mechanic->delete();
        AdminLog::record("Deleted mechanic {$mechanic->name}");

        return back()->with('success', 'Mechanic deleted.');
    }

    private function details(Request $request): array
    {
        $data = $request->validate(self::RULES, ['photo.*' => 'Choose a JPG, PNG or WebP picture under 1 MB.', 'new_specialty.required' => 'Enter the new specialty.', 'new_specialty.not_in' => 'Enter the name of the specialty, for example Tyres.', 'new_specialty.regex' => 'Enter the name of the specialty, for example Tyres.'] + Rules::MESSAGES);
        if ($new = $data['new_specialty'] ?? null) {
            // Typed again in other capitals, it is still the same specialty.
            $names = Specialty::pluck('name')->merge(Mechanic::specialties());
            $data['specialty'] = $names->first(fn ($s) => mb_strtolower($s) === mb_strtolower($new), $new);
            // The standard services already have a description. An empty box keeps the one saved before.
            if (! in_array($data['specialty'], array_column(Mechanic::SERVICES, 0))) {
                Specialty::updateOrCreate(['name' => $data['specialty']], array_filter(['description' => $data['new_description'] ?? null]));
            }
        }

        return Arr::only($data, ['name', 'specialty', 'experience']);
    }

    private function savePhoto(Request $request, Mechanic $mechanic): void
    {
        $file = $request->file('photo');
        $mechanic->photo()->updateOrCreate([], ['type' => $file->getMimeType(), 'data' => base64_encode($file->getContent())]);
    }
}
