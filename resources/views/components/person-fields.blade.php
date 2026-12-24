@props(['known' => null])
<fieldset>
    <legend>You</legend>
    <div class="pair">
        <x-field name="name" label="Name" minlength="2" maxlength="60" autocomplete="name" :value="old('name', $known['name'] ?? '')" />
        <x-field name="phone" label="Phone number" minlength="6" maxlength="20" type="tel" autocomplete="tel" :value="old('phone', $known['phone'] ?? '')" />
    </div>
    <x-field name="address" label="Address (optional)" minlength="5" maxlength="150" autocomplete="street-address" :required="false" :value="old('address', $known['address'] ?? '')" />
</fieldset>
