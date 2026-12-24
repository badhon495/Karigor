@extends('layouts.app')
@section('title', 'Log in')

@section('content')
<div class="wrap page narrow">
    <h1>Log in</h1>
    <p class="lead">An account keeps your appointments together. Booking works without one too.</p>
    @include('account.status')
    @if (config('app.demo'))
        <p class="notice">Demo login: <strong>{{ Database\Seeders\DatabaseSeeder::CUSTOMER_EMAIL }}</strong> or <strong>01000000001</strong><br>Password: <strong>{{ Database\Seeders\DatabaseSeeder::PASSWORD }}</strong></p>
    @endif
    <form method="POST" action="{{ url('/account/login') }}">
        @csrf
        <x-field name="login" label="Email or phone number" maxlength="100" autocomplete="username" autocapitalize="none" />
        <x-field name="password" label="Password" maxlength="255" type="password" autocomplete="current-password" />
        <button class="button">Log in</button>
    </form>
    <p class="after-board"><a href="{{ url('/account/register') }}">Create an account</a><br><a href="{{ route('password.request') }}">Reset your password</a></p>
</div>
@endsection
