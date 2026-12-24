@extends('layouts.app')
@section('title', 'Edit profile')

@section('content')
<div class="wrap page narrow">
    <h1>Edit profile</h1>
    <p class="lead">{{ auth()->user()->email }}</p>
    @include('account.status')
    <p class="after-board">These details fill in the form next time you book. Appointments you already booked stay as they are. You can log in with this phone number.</p>
    @if ($errors->any())<p class="notice bad" role="alert">Nothing is saved yet. Fix what is marked below.</p>@endif
    <form method="POST" action="{{ url('/account/details') }}">
        @csrf @method('PUT')
        <x-person-fields :known="$known" />
        <x-car-fields :known="$known" />
        <button class="button">Save details</button>
    </form>
</div>
@endsection
