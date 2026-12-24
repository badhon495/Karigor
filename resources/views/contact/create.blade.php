@extends('layouts.app')
@section('title', 'Contact us')

@section('content')
<div class="wrap page narrow">
    <h1>Contact the workshop</h1>
    <p class="lead">Tell us what went wrong and how to reach you.</p>

    @if (session('success'))<p class="notice good" role="status">{{ session('success') }}</p>@endif
    @error('error')<p class="notice bad" role="alert">{{ $message }}</p>@enderror

    <form action="{{ url('/contact-admin') }}" method="POST">
        @csrf
        <div class="pair">
            <x-field name="user_name" label="Your name" minlength="2" maxlength="60" autocomplete="name" />
            <x-field name="phone" label="Phone number" minlength="6" maxlength="20" type="tel" autocomplete="tel" />
        </div>
        <x-field name="problem_type" label="What is it about?" type="select">
            <option value="">Choose one</option>
            @foreach ($types as $type)
                <option value="{{ $type }}" @selected(old('problem_type') === $type)>{{ $type }}</option>
            @endforeach
        </x-field>
        <x-field name="problem_description" label="What happened?" minlength="10" maxlength="1000" type="textarea" rows="5" />
        <button class="button">Send message</button>
    </form>
</div>
@endsection
