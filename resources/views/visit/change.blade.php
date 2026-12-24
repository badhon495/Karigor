@extends('layouts.app')
@section('title', 'Change appointment')

@section('content')
<div class="wrap page">
    <h1>Change appointment</h1>
    <p class="lead">Now: {{ Carbon\Carbon::parse($appointment->appointment_date)->format('l j F') }}, {{ $appointment->time_slot }} with {{ $appointment->mechanic->name }}. It stays booked until you save.</p>

    <form action="{{ $appointment->changeUrl() }}" method="POST" id="booking" data-text="{{ json_encode([
        'none' => 'Choose a time.',
        'lost' => 'Not free on this date: :list.',
        'at' => ':mechanic at :time',
        'failed' => 'Could not load times for that date. Check your connection, then choose the date again.',
    ]) }}">
        @csrf @method('PUT')
        <fieldset>
            <legend>New date and time</legend>
            @include('appointment.date')
            <div class="error" id="board-status" role="status">{{ $errors->first('pick') }}</div>
            @include('appointment.board', ['mode' => 'one'])
        </fieldset>
        <button class="button" id="book">Save change</button>
    </form>
</div>
@endsection
