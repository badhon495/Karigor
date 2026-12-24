@extends('layouts.app')
@section('title', 'Fake bookings')

@section('content')
<div class="wrap page">
    <h1>Fake bookings by {{ $job->name }}?</h1>
    <p class="lead">
        @if ($job->source)
            These upcoming appointments share the phone number {{ $job->phone }} or the same internet connection. Mobile customers can share a connection, so untick anyone you recognise.
        @else
            These upcoming appointments share the phone number {{ $job->phone }}. Untick any that are real.
        @endif
    </p>
    @include('account.status')
    <form method="POST" action="{{ url('/admin/block/'.$job->id) }}" data-confirm="Delete the ticked appointments and save the blocks? Deleted appointments cannot be brought back.">
        @csrf
        <fieldset>
            <legend>Delete</legend>
            <div class="needs">
                @forelse ($matches as $a)
                    <label><input type="checkbox" name="ids[]" value="{{ $a->id }}" checked> <span><strong>{{ $a->name }}, {{ $a->phone }}</strong> {{ Carbon\Carbon::parse($a->appointment_date)->format('D j M') }}, {{ $a->time_slot }}, {{ $a->mechanic->name }}. {{ $a->car_license }}</span></label>
                @empty
                    <p>No upcoming appointments left.</p>
                @endforelse
            </div>
        </fieldset>
        <fieldset>
            <legend>Block from booking online</legend>
            <div class="needs">
                <label><input type="checkbox" name="block[]" value="phone" checked> <span><strong>Phone number {{ $job->phone }}</strong> Until you unblock it.</span></label>
                @if ($job->source)
                    <label><input type="checkbox" name="block[]" value="connection" checked> <span><strong>This internet connection</strong> For {{ App\Models\Block::CONNECTION_DAYS }} days, because connections pass to other people.</span></label>
                @endif
            </div>
        </fieldset>
        <div class="dialog-actions">
            <button class="button">Delete and block</button>
            <a href="{{ route('admin.dashboard', ['tab' => 'appointments']) }}">Back</a>
        </div>
    </form>
</div>
@endsection
