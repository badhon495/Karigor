@extends('layouts.app')
@section('title', 'Create an account')

@section('content')
<div class="wrap page narrow">
    <h1>Create an account</h1>
    <p class="lead">See your appointments in one place and change them online, and skip retyping your details. Log in with your email or phone number.</p>
    <form method="POST" action="{{ url('/account/register') }}">
        @csrf
        <x-person-fields />
        <x-car-fields />
        <fieldset>
            <legend>Login</legend>
            <x-field name="email" label="Email" maxlength="100" type="email" autocomplete="username" />
            <x-field name="password" label="Password" minlength="8" maxlength="72" type="password" hint="At least 8 characters" autocomplete="new-password" />
            <x-field name="password_confirmation" label="Password again" minlength="8" maxlength="72" type="password" autocomplete="new-password" />
        </fieldset>
        <button class="button">Create account</button>
    </form>
</div>
@endsection
