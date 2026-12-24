@props(['name', 'label', 'type' => 'text', 'hint' => null])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    @if ($hint)<p class="hint" id="{{ $name }}-hint">{{ $hint }}</p>@endif
    @php
        // The address bar and old input can hold arrays, which cannot be printed.
        $value = $attributes->get('value') ?? old($name);
        $value = is_scalar($value) ? $value : '';
        $described = trim(($hint ? "$name-hint " : '').($errors->has($name) ? "$name-error" : ''));
        $control = $attributes->except('value')->merge(['id' => $name, 'name' => $name, 'required' => true])
            ->merge($described ? ['aria-describedby' => $described] : [])
            ->merge($errors->has($name) ? ['aria-invalid' => 'true'] : []);
    @endphp
    @if ($type === 'textarea')
        <textarea {{ $control }}>{{ $value }}</textarea>
    @elseif ($type === 'select')
        <select {{ $control }}>{{ $slot }}</select>
    @elseif ($type === 'password')
        <input type="password" {{ $control }}>
    @else
        <input type="{{ $type }}" {{ $control->merge(['value' => $value]) }}>
    @endif
    @error($name)<p class="error" id="{{ $name }}-error">{{ $message }}</p>@enderror
</div>
