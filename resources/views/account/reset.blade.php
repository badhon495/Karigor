@extends('layouts.app')
@section('title', 'Choose a new password')

@section('content')
<div class="wrap page narrow">
    <h1>Choose a new password</h1>
    <form method="POST" action="{{ url('/account/reset-password') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" label="Email" maxlength="191" type="email" autocomplete="username" :value="old('email') ?? request('email')" />
        <x-field name="password" label="New password" minlength="8" maxlength="72" type="password" hint="At least 8 characters" autocomplete="new-password" />
        <x-field name="password_confirmation" label="New password again" minlength="8" maxlength="72" type="password" autocomplete="new-password" />
        <button class="button">Change password</button>
    </form>
</div>
@endsection
