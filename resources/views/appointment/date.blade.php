<div class="field date">
    <label for="appointment_date">Date</label>
    <input type="date" id="appointment_date" name="appointment_date" value="{{ $date }}" min="{{ today()->toDateString() }}" max="{{ App\Models\Appointment::lastDate() }}" required>
    @error('appointment_date')<p class="error">{{ $message }}</p>@enderror
</div>
