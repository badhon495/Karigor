{{-- Found with one detail only. Nothing here may help a stranger guess the other one. --}}
@use('App\Models\Appointment')
@php([$next, $past] = $appointments->partition->isCurrent())
<p class="notice">To see all details, enter both your phone number and your car licence number.</p>
@include('visit.how-to-change', ['jobs' => $appointments])
@foreach (['Coming up' => $next->reverse(), 'Past' => $past] as $heading => $jobs)
@if ($jobs->isNotEmpty())<h2>{{ $heading }}</h2>@endif
@foreach ($jobs as $a)
    <article class="visit">
        <div>
            <h3>{{ Carbon\Carbon::parse($a->appointment_date)->format('D j M Y') }}</h3>
            @if ($a->car_model)<p>{{ $a->car_model }}</p>@endif
        </div>
        <div>
            <p><strong>{{ $a->time_slot ?? 'Time not set' }}</strong><br>{{ $a->mechanic->name }}<span class="muted">, {{ $a->mechanic->specialty ?? 'General' }}</span></p>
            <p class="status {{ $a->status }}">{{ Appointment::STATUSES[$a->status] }}</p>
        </div>
    </article>
@endforeach
@endforeach
