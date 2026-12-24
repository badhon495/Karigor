@extends('layouts.app')
@section('title', 'Something broke')

@section('content')
<div class="wrap page">
    <h1>Something broke on our side</h1>
    <p class="lead">Your last action may not have been saved. Try again in a few minutes.</p>
    <p class="after-board"><a href="{{ url('/') }}">Go to the home page</a></p>
</div>
@endsection
