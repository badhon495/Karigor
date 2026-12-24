@extends('layouts.app')
@use('App\Models\Appointment')
@php
    $first = $jobs->first();
    $total = $jobs->sum('price');
    $invoice = $jobs->contains(fn ($j) => $j->price !== null);
    $day = Carbon\Carbon::parse($first->appointment_date)->format('l j F Y');
    $title = match (true) {
        (bool) session('booked') => 'Booked for '.$day,
        $invoice => 'Invoice K-'.str_pad((string) $jobs->min('id'), 6, '0', STR_PAD_LEFT),
        default => 'Your visit',
    };
@endphp
@section('title', $title)

@section('content')
<div class="wrap page narrow receipt">
    <h1>{{ $title }}</h1>
    <p class="lead">@if (session('booked'))Bring the car to the workshop a few minutes before the first time. @if ($sendsMail && $first->email) A confirmation is on its way to {{ $first->email }}. @endif @else{{ $day }}@endif</p>
    @include('account.status')

    <dl class="facts">
        <div><dt>Name</dt><dd>{{ $first->name }}</dd></div>
        @if ($first->car_model)<div><dt>Car model</dt><dd>{{ $first->car_model }}</dd></div>@endif
        <div><dt>Licence number</dt><dd>{{ $first->car_license }}</dd></div>
        <div><dt>Engine number</dt><dd>{{ $first->car_engine }}</dd></div>
    </dl>

    <ul class="receipt-jobs">
        @foreach ($jobs as $job)
            <li>
                <div>
                    <p><strong>{{ $jobs->pluck('appointment_date')->unique()->count() > 1 ? Carbon\Carbon::parse($job->appointment_date)->format('D j M Y').', ' : '' }}{{ $job->time_slot }}</strong></p>
                    <p>{{ $job->mechanic->name }}<span class="muted">, {{ $job->mechanic->specialty ?? 'General' }}</span></p>
                    @if ($job->problem)<p class="muted">{{ $job->problem }}</p>@endif
                    @if ($job->work_done)<p>Done: {{ $job->work_done }}</p>@endif
                    @if ($job->status !== 'booked')<p class="status {{ $job->status }}">{{ Appointment::STATUSES[$job->status] }}</p>@endif
                </div>
                @if ($job->price !== null)<strong class="price">{{ 'BDT '.number_format($job->price) }}</strong>
                @elseif ($job->canBeChangedBy(auth()->user()))<a class="no-print" href="{{ $job->changeUrl() }}">Change<span class="sr"> {{ $job->time_slot }}</span></a>@endif
            </li>
        @endforeach
        @if ($invoice)<li class="total"><strong>Total</strong><strong class="price">{{ 'BDT '.number_format($total) }}</strong></li>@endif
    </ul>

    @include('visit.how-to-change')
    <div class="receipt-actions no-print">
        @if ($jobs->contains->isUpcoming())<a class="button" href="{{ Appointment::visitUrl($jobs, 'visit.calendar') }}">Add to calendar</a>@endif
        <button type="button" class="{{ $jobs->contains->isUpcoming() ? 'text-button' : 'button' }}" data-print>Print</button>
    </div>
    @guest <p class="after-board no-print">Keep this page’s address to come back, or use your phone and licence number. <a href="{{ url('/track') }}">Track appointment</a></p> @endguest
</div>
@endsection
