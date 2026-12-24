@extends('layouts.app')
@php
    [$title, $text] = match ($exception->getStatusCode()) {
        403 => ['This link does not work', 'It may be incomplete, or work on the car has started. Track your appointment, or call the workshop.'],
        404 => ['Page not found', 'The address may be mistyped, or the page has moved.'],
        419 => ['This page expired', 'It was open too long. Go back, reload the page and send the form again.'],
        429 => ['Too many tries', 'Wait a minute, then try again.'],
        default => ['That did not work', 'Go back and try again.'],
    };
@endphp
@section('title', $title)

@section('content')
<div class="wrap page">
    <h1>{{ $title }}</h1>
    <p class="lead">{{ $text }}</p>
    <p class="after-board"><a href="{{ url('/') }}">Go to the home page</a></p>
</div>
@endsection
