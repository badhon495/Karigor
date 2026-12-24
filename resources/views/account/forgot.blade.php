@extends('layouts.app')
@section('title', 'Reset your password')

@section('content')
<div class="wrap page narrow">
    <h1>Reset your password</h1>
    <p class="lead">Enter your account email to get a reset link.</p>
    @unless ($sendsMail)<p class="notice">This demo has no mail server. The link is written to the server log instead.</p>@endunless
    @include('account.status')
    <form method="POST" action="{{ url('/account/forgot-password') }}">
        @csrf
        <x-field name="email" label="Email" maxlength="191" type="email" autocomplete="username" />
        <button class="button">Send reset link</button>
    </form>
</div>
@endsection
