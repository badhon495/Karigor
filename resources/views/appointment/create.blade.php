@extends('layouts.app')
@section('title', 'Book appointment')

@section('content')
<div class="wrap page">
    <h1>Book an appointment</h1>
    @guest<p class="lead">No account needed. To change or cancel online later, <a href="{{ route('login') }}">log in</a> first, or give the same phone number and email as your account.</p>@endguest

    @if ($errors->any())
        <p class="notice bad" role="alert">{{ $errors->first('limit') ?: $errors->first('database') ?: 'Nothing is booked yet. Fix what is marked below.' }}</p>
    @endif

    <form action="{{ url('/book-appointment') }}" method="POST" id="booking" data-text="{{ json_encode([
        'many' => 'Book :count appointments',
        'none' => 'Choose at least one time.',
        'lost' => 'Not free on this date, so removed: :list.',
        'at' => ':mechanic at :time',
        'failed' => 'Could not load times for that date. Check your connection, then choose the date again.',
    ]) }}">
        @csrf
        <fieldset id="needs">
            <legend>What does your car need?</legend>
            <p class="hint">Tick what fits to see only the mechanics who do that work. Not sure? Skip this to see everyone.</p>
            <div class="needs">
                @foreach (App\Models\Mechanic::offered($mechanics) as $key => [$name, $signs])
                    <label><input type="checkbox" name="need[]" value="{{ $key }}" @checked(in_array($key, $needs))> <span><strong>{{ $name }}</strong> {{ $signs }}</span></label>
                @endforeach
            </div>
        </fieldset>
        <fieldset>
            <legend>Date and time</legend>
            @include('appointment.date')
            <p class="hint">Pick one mechanic for each time. If your car needs several specialists, pick more than one time.</p>
            <div class="error" id="board-status" role="status">@foreach (collect($errors->get('slots'))->merge($errors->get('slots.*'))->flatten()->unique() as $message)<p>{{ $message }}</p>@endforeach</div>
            @include('appointment.board', ['mode' => 'many'])
            <div class="jobs" id="jobs">
                @foreach (App\Models\Appointment::TIME_SLOTS as $slot => $hour)
                    <div class="job" data-hour="{{ $hour }}" hidden>
                        <div class="job-head">
                            <strong>{{ $slot }}, <span data-who></span></strong>
                            <button type="button" class="text-button danger" data-remove>Remove<span class="sr"> {{ $slot }}</span></button>
                        </div>
                        <div class="field">
                            <label for="problem-{{ $hour }}">What should they look at? (optional)</label>
                            <textarea id="problem-{{ $hour }}" name="problems[{{ $hour }}]" rows="2" maxlength="500" @error("problems.$hour") aria-invalid="true" aria-describedby="problem-{{ $hour }}-error" @enderror>{{ is_string(old("problems.$hour")) ? old("problems.$hour") : '' }}</textarea>
                            @error("problems.$hour")<p class="error" id="problem-{{ $hour }}-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </fieldset>
        <x-car-fields :known="$known" />
        <fieldset>
            <legend>You</legend>
            <div class="pair">
                <x-field name="name" label="Name" minlength="2" maxlength="60" autocomplete="name" :value="old('name', $known['name'] ?? '')" />
                <x-field name="phone" label="Phone number" minlength="6" maxlength="20" type="tel" autocomplete="tel" :value="old('phone', $known['phone'] ?? '')" />
            </div>
            <x-field name="email" label="Email (optional)" maxlength="100" type="email" :hint="$sendsMail ? 'We send a confirmation and a reminder, and tell you when your car is ready' : 'This demo has no mail server, so nothing will be sent'" autocomplete="email" :required="false" :value="old('email', $known['email'] ?? '')" />
            <x-field name="address" label="Address (optional)" minlength="5" maxlength="150" autocomplete="street-address" :required="false" :value="old('address', $known['address'] ?? '')" />
        </fieldset>
        <button class="button" id="book">Book appointment</button>
    </form>
</div>
@endsection
