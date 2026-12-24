@extends('layouts.app')
@section('title', 'Admin login')

@section('content')
<div class="wrap page narrow">
    <h1>Admin login</h1>
    @if (session('error'))<p class="notice bad" role="alert">{{ session('error') }}</p>@endif
    @if (config('app.demo'))
        <p class="notice">Demo login: <strong>{{ Database\Seeders\DatabaseSeeder::ADMIN_EMAIL }}</strong> with password <strong>{{ Database\Seeders\DatabaseSeeder::PASSWORD }}</strong></p>
    @endif
    <form method="POST" action="{{ url('/admin/login') }}">
        @csrf
        <x-field name="email" label="Email" maxlength="191" type="email" autocomplete="username" />
        <x-field name="password" label="Password" maxlength="255" type="password" autocomplete="current-password" />
        <button class="button">Log in</button>
    </form>
</div>
@endsection
