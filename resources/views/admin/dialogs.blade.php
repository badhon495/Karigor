<dialog id="reschedule" aria-labelledby="reschedule-title">
    <form method="POST">
        @csrf @method('PUT')
        <h2 id="reschedule-title">Change appointment</h2>
        <x-field name="appointment_date" label="Date" type="date" min="2000-01-01" :max="today()->addYear()->toDateString()" />
        <x-field name="mechanic_id" label="Mechanic" type="select">
            @foreach ($mechanics as $m)<option value="{{ $m->id }}">{{ $m->name }}{{ $m->is_active ? '' : ' (not taking bookings)' }}</option>@endforeach
        </x-field>
        <x-field name="time_slot" label="Time" type="select">
            <option value="">Choose a time</option>
            @foreach (array_keys(App\Models\Appointment::TIME_SLOTS) as $slot)<option value="{{ $slot }}">{{ $slot }}</option>@endforeach
        </x-field>
        <div class="dialog-actions">
            <button class="button">Save changes</button>
            <button type="button" class="text-button" data-close>Cancel</button>
        </div>
    </form>
</dialog>

<dialog id="job" aria-labelledby="job-title">
    <form method="POST">
        @csrf @method('PUT')
        <h2 id="job-title">Update job</h2>
        <x-field name="status" label="Status" type="select">
            @foreach (App\Models\Appointment::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
        </x-field>
        <x-field name="work_done" label="Work done (optional)" type="textarea" rows="3" maxlength="500" :required="false" />
        <x-field name="price" label="Charge in taka (optional)" type="number" min="0" max="10000000" step="1" hint="The customer sees this on the invoice" :required="false" />
        <div class="dialog-actions">
            <button class="button">Save job</button>
            <button type="button" class="text-button" data-close>Cancel</button>
        </div>
    </form>
</dialog>
