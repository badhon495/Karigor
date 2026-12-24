@props(['known' => null])
<fieldset>
    <legend>Car details</legend>
    <x-field name="car_model" label="Car model" minlength="2" maxlength="60" hint="For example Toyota Axio 2015" :value="old('car_model', $known['car_model'] ?? '')" />
    <div class="pair">
        <x-field name="car_license" label="Licence number" minlength="3" maxlength="30" autocapitalize="characters" :value="old('car_license', $known['car_license'] ?? '')" />
        <x-field name="car_engine" label="Engine number" minlength="3" maxlength="30" autocapitalize="characters" :value="old('car_engine', $known['car_engine'] ?? '')" />
    </div>
</fieldset>
