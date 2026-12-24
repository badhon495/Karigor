{{-- Needs $jobs. Says who can change or cancel those still to come: an account that owns them, or else the workshop. --}}
@php($open = $jobs->filter->isUpcoming())
@if ($open->contains(fn ($a) => $a->canBeChangedBy(auth()->user())))
    <p class="notice no-print">Change or cancel in <a href="{{ url('/account') }}">My appointments</a>.</p>
@elseif ($open->contains(fn ($a) => $a->user_id !== null))
    <p class="notice no-print">Booked with an account. <a href="{{ url('/account') }}">Log in with that account</a> to change or cancel.</p>
@endif
@php($guests = $open->filter(fn ($a) => $a->user_id === null && ! $a->canBeChangedBy(auth()->user())))
@if ($guests->isNotEmpty())
    <p class="notice no-print">Booked without logging in. To change or cancel, call <a href="tel:{{ preg_replace('/[^\d+]/', '', config('app.phone')) }}">{{ config('app.phone') }}</a> or email <a href="mailto:{{ config('app.email') }}">{{ config('app.email') }}</a>.@if ($guests->contains(fn ($a) => $a->email !== null)) You can also <a href="{{ url('/account') }}">log in</a> to an account with the same phone number and email.@endif</p>
@endif
