{{-- Needs $appointments. $cancel is the URL that cancels them, and only a logged-in customer's own list has it. --}}
@use('App\Models\Appointment')
@php
    [$next, $past] = $appointments->groupBy(fn ($a) => $a->appointment_date.' '.$a->carKey())
        ->partition(fn ($visit) => $visit->contains->isCurrent());
@endphp
@foreach (['Coming up' => $next->sortKeys(), 'Past' => $past->sortKeysDesc()] as $heading => $visits)
@if ($visits->isNotEmpty())<h2>{{ $heading }}</h2>@endif
@foreach ($visits as $visit)
    @php
        $first = $visit->first();
        $upcoming = $visit->filter->isUpcoming();
        $mine = isset($cancel) ? $visit->filter->canBeChangedBy(auth()->user()) : collect();
        $day = Carbon\Carbon::parse($first->appointment_date)->format('D j M Y');
    @endphp
    <article class="visit">
        <div>
            <h3>{{ $day }}</h3>
            <p>{{ $first->car_license }}<br><span class="muted">@if ($first->car_model){{ $first->car_model }}<br>@endif Engine {{ $first->car_engine }}</span></p>
        </div>
        <div>
            <ul>
                @foreach ($visit->sortBy(fn ($a) => Appointment::TIME_SLOTS[$a->time_slot] ?? 0) as $a)
                    <li>
                        <div>
                            <p><strong>{{ $a->time_slot ?? 'Time not set' }}</strong><br>{{ $a->mechanic->name }}<span class="muted">, {{ $a->mechanic->specialty ?? 'General' }}</span></p>
                            @if ($a->problem)<p class="muted prose">{{ $a->problem }}</p>@endif
                            @if ($a->work_done)<p class="prose">Done: {{ $a->work_done }}</p>@endif
                            @if ($a->status !== 'booked')<p class="status {{ $a->status }}">{{ Appointment::STATUSES[$a->status] }}@if ($a->price !== null), {{ 'BDT '.number_format($a->price) }}@endif</p>@endif
                        </div>
                        @if ($mine->contains($a))
                            <div class="job-actions">
                                <a href="{{ $a->changeUrl() }}">Change<span class="sr"> {{ $a->time_slot }}, {{ $a->mechanic->name }}</span></a>
                                @include('appointment.cancel', ['ids' => [$a->id], 'text' => 'Cancel', 'for' => $a->time_slot.', '.$a->mechanic->name, 'confirm' => 'Cancel '.$a->time_slot.' with '.$a->mechanic->name.'? The time will be offered to someone else.'])
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="visit-actions">
                <a href="{{ Appointment::visitUrl($visit) }}">{{ $visit->contains(fn ($a) => $a->price !== null) ? 'See invoice' : 'See visit' }}<span class="sr"> {{ $day }}</span></a>
                @if ($upcoming->isNotEmpty())
                    <a href="{{ url('/book-appointment') }}?date={{ $first->appointment_date }}">Add another specialist that day</a>
                    @if ($mine->count() > 1)
                        @include('appointment.cancel', ['ids' => $mine->modelKeys(), 'text' => 'Cancel all '.$mine->count(), 'for' => $day, 'confirm' => 'Cancel all '.$mine->count().' appointments on '.$day.'?'])
                    @endif
                @endif
            </div>
        </div>
    </article>
@endforeach
@endforeach
