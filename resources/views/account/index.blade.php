@extends('layouts.app')
@section('title', 'My appointments')

@section('content')
<div class="wrap page narrow">
    <h1>My appointments</h1>
    @include('account.status')

    <section class="results">
        @if ($appointments->isNotEmpty())
            @include('appointment.visits', ['cancel' => url('/account/appointments')])
        @else
            <p>Nothing booked with this account yet. <a href="{{ url('/book-appointment') }}">Book an appointment</a></p>
        @endif
    </section>
</div>
@endsection
