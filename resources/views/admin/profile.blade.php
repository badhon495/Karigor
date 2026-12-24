@extends('layouts.app')
@section('title', 'Edit profile')

@section('content')
<div class="wrap page narrow">
    @php($signedIn = request()->attributes->get('admin'))
    <h1>Edit profile</h1>
    <p class="lead">{{ $signedIn->name }}, {{ $signedIn->email }}</p>
    @if (session('success'))<p class="notice good" role="status">{{ session('success') }}</p>@endif
    <form method="POST" action="{{ url('/admin/header') }}">
        @csrf @method('PUT')
        <fieldset>
            <legend>Header links</legend>
            <p class="hint">Choose the two pages you use most. Only your own header changes.</p>
            <div class="pair">
                @foreach (['first' => 'First link', 'second' => 'Second link'] as $name => $label)
                    <x-field :name="$name" :label="$label" type="select">
                        @foreach (App\Models\Admin::TABS as $key => $tabName)
                            <option value="{{ $key }}" @selected($key === old($name, $signedIn->headerTabs()[$loop->parent->index]))>{{ $tabName }}</option>
                        @endforeach
                    </x-field>
                @endforeach
            </div>
            <button class="button">Save header links</button>
        </fieldset>
    </form>
    <form method="POST" action="{{ url('/admin/password') }}">
        @csrf @method('PUT')
        <fieldset>
            <legend>Change password</legend>
            <x-field name="current_password" label="Current password" maxlength="255" type="password" autocomplete="current-password" />
            <x-field name="password" label="New password" minlength="8" maxlength="72" type="password" hint="At least 8 characters" autocomplete="new-password" />
            <x-field name="password_confirmation" label="New password again" minlength="8" maxlength="72" type="password" autocomplete="new-password" />
            <button class="button">Change password</button>
        </fieldset>
    </form>
</div>
@endsection
