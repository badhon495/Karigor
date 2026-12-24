@extends('layouts.app')
@section('title', 'Track appointment')

@section('content')
<div class="wrap page narrow">
    <h1>Track your appointment</h1>
    <p class="lead">Enter the phone number or the car licence number you booked with. Enter both to see all details.</p>
    @include('account.status')
    @include('track.form', ['dates' => true])

    @isset($appointments)
        <section class="results" aria-live="polite">
            @if ($appointments->isNotEmpty() && $proven)
                @include('visit.how-to-change', ['jobs' => $appointments])
                @include('appointment.visits')
            @elseif ($appointments->isNotEmpty())
                @include('track.summary')
            @else
                <p class="notice">No appointment matches what you entered. Check it{{ request('from') || request('to') ? ', or clear the dates' : '' }}. <a href="{{ url('/book-appointment') }}">Book an appointment</a></p>
            @endif
        </section>
    @endisset
</div>
@endsection
