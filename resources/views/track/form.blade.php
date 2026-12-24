<form action="{{ url('/track') }}" method="POST" class="lookup">
    @csrf
    <x-field name="phone" label="Phone number" minlength="6" maxlength="30" type="tel" autocomplete="tel" :required="false" :value="request('phone')" />
    <x-field name="car_license" label="Car licence number" maxlength="191" autocapitalize="characters" :required="false" :value="request('car_license')" />
    @if ($dates ?? false)
        <x-field name="from" label="From date (optional)" type="date" min="2000-01-01" :max="today()->addYear()->toDateString()" :required="false" :value="request('from')" />
        <x-field name="to" label="To date (optional)" type="date" min="2000-01-01" :max="today()->addYear()->toDateString()" :required="false" :value="request('to')" />
    @endif
    <button class="button">Find appointments</button>
</form>
