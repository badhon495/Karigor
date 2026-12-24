{{-- For adding and editing. $mechanic is set only when editing. --}}
@php
    $mechanic ??= null;
    $specialty = old('specialty', $mechanic?->specialty);
@endphp
<x-field name="name" label="Name" minlength="2" maxlength="60" :value="old('name', $mechanic?->name)" />
<x-field name="specialty" label="Specialty" type="select">
    <option value="">Choose a specialty</option>
    @foreach (App\Models\Mechanic::specialties() as $s)
        <option @selected($s === $specialty)>{{ $s }}</option>
    @endforeach
    <option value="new" @selected($specialty === 'new')>Add a new specialty…</option>
</x-field>
<div id="new-specialty">
    <x-field name="new_specialty" label="New specialty" minlength="2" maxlength="60" hint="Only for “Add a new specialty”. Customers can then choose it when they book" :required="false" />
    <x-field name="new_description" label="Description (optional)" minlength="5" maxlength="120" hint="Customers see this under the new specialty, for example: Punctures, worn tyres or a wobbling wheel." :required="false" />
</div>
<x-field name="experience" label="Experience in years" type="number" min="0" max="80" :value="old('experience', $mechanic?->experience)" />
@if ($mechanic?->photo)
    <div class="field photo">
        <img src="{{ url('/mechanic-photo/'.$mechanic->id) }}?v={{ $mechanic->photo->updated_at->timestamp }}" alt="Current photo of {{ $mechanic->name }}" width="96" height="96">
        <label><input type="checkbox" name="remove_photo" value="1"> Remove this photo</label>
    </div>
@endif
<div class="field">
    <label for="photo">Photo (optional)</label>
    <p class="hint" id="photo-hint">JPG, PNG or WebP. It is cropped to a square and made small before it is sent.</p>
    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="photo-hint">
    @error('photo')<p class="error">{{ $message }}</p>@enderror
</div>
