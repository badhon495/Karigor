@extends('layouts.app')

@section('content')
<section class="hero">
    <div class="wrap">
        <div class="hero-copy">
            <h1>Your car.<br>Your mechanic.<br>Your time.</h1>
            <p>Each mechanic at Karigor takes four cars a day, one at a time. Need more than one specialist? Book them all in one visit, without an account.</p>
            <a class="button" href="{{ url('/book-appointment') }}">Book appointment</a>
        </div>
        <div class="hero-board">
            <h2>Free on {{ Carbon\Carbon::parse($date)->format('l j F') }}</h2>
            {{-- Those with a free time first. Phones show only three, see app.css. --}}
            @include('appointment.board', ['mechanics' => $mechanics->sortByDesc(fn ($m) => $m->open_slots !== [])->take(5)])
            <p class="after-board"><a href="{{ url('/book-appointment') }}">@if ($mechanics->count() > 3)See all {{ $mechanics->count() }} mechanics and other dates @else Choose another date @endif</a></p>
        </div>
    </div>
</section>

<div class="wrap split">
    <section>
        <h2>What does your car need?</h2>
        <ul class="services">
            @foreach (App\Models\Mechanic::offered($mechanics) as $key => [$name, $signs])
                <li><a href="{{ url('/book-appointment') }}?need[]={{ $key }}">{{ $name }}</a><span>{{ $signs }}</span></li>
            @endforeach
        </ul>
    </section>
    <section>
        <h2>Already booked?</h2>
        @auth
            <p>See, change or cancel your appointments.</p>
            <p class="after-board"><a class="button" href="{{ url('/account') }}">My appointments</a></p>
        @else
            <p>Find your appointment with your phone number or car licence number.</p>
            @include('track.form')
        @endauth
    </section>
</div>
@endsection
