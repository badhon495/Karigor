@php
    $n = $appointments->count();
    $site = rtrim(config('app.url'), '/');
@endphp
Hello {!! $appointments->first()->name !!},

{!! match (true) {
    $event === 'ready' => 'Your car is ready to collect from Karigor car workshop.',
    $event === 'reminder' => 'Your car is due at Karigor car workshop tomorrow.',
    $n === 1 => "Your appointment at Karigor car workshop is {$event}.",
    default => "Your {$n} appointments at Karigor car workshop are {$event}.",
} !!}

Car licence: {!! $appointments->first()->car_license !!}
@foreach ($appointments as $a)

{!! Carbon\Carbon::parse($a->appointment_date)->format('l j F Y') !!}, {!! $a->time_slot !!}
Mechanic: {!! $a->mechanic->name !!}
@if ($event !== 'ready' && $a->problem)
To look at: {!! $a->problem !!}
@endif
@if ($event === 'ready' && $a->work_done)
Done: {!! $a->work_done !!}
@endif
@if ($event === 'ready' && $a->price !== null)
Charge: {!! 'BDT '.number_format($a->price) !!}
@endif
@endforeach

@if ($event === 'cancelled')
Book another time: {!! $site.'/book-appointment' !!}
@else
See this visit: {!! $site.App\Models\Appointment::visitUrl($appointments) !!}
@if ($appointments->first()->user_id)
Log in to change or cancel: {!! $site.'/account' !!}
@else
To change or cancel, call {!! config('app.phone') !!} or email {!! config('app.email') !!}
Or log in to an account with the same phone number and email: {!! $site.'/account' !!}
@endif
@endif
