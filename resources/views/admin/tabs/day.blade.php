@use('Carbon\Carbon')
@use('App\Models\Appointment')
@php($day = Carbon::parse($date))
<div class="filters">
    <nav aria-label="Days">
        <a href="{{ route('admin.dashboard', ['date' => $day->copy()->subDay()->toDateString()]) }}" rel="prev">Previous day</a>
        <a href="{{ route('admin.dashboard') }}" @if ($day->isToday()) aria-current="page" @endif>Today</a>
        <a href="{{ route('admin.dashboard', ['date' => $day->copy()->addDay()->toDateString()]) }}" rel="next">Next day</a>
    </nav>
    <form class="no-print" id="jump">
        <label class="sr" for="date">Go to date</label>
        <input type="date" id="date" name="date" value="{{ $date }}" min="2000-01-01" max="{{ today()->addYear()->toDateString() }}" required>
        <button class="button">Show day</button>
        <button type="button" class="text-button" data-print>Print</button>
    </form>
</div>
@if ($closure)<p class="notice">The workshop is closed{{ $closure->reason ? ': '.$closure->reason : '' }}.</p>@endif
<div class="day" role="table" aria-label="Appointments by mechanic and time">
    <div class="day-row day-head" role="row">
        <span role="columnheader">Mechanic</span>
        @foreach (Appointment::TIME_SLOTS as $slot => $hour)<span role="columnheader">{{ $slot }}</span>@endforeach
    </div>
    @forelse ($rows as $m)
        @php($mine = $jobs->get($m->id, collect())->groupBy('time_slot'))
        @php($away = $closure || $off->contains($m->id))
        <div class="day-row" role="row">
            <div role="rowheader"><strong>{{ $m->name }}</strong><br><span class="muted">{{ $away ? 'Not working' : ($m->is_active ? $m->specialty : 'Not taking bookings') }}</span></div>
            @foreach (Appointment::TIME_SLOTS as $slot => $hour)
                <div role="cell" @class(['cell', 'free' => ! $mine->has($slot)])>
                    <span class="cell-time" aria-hidden="true">{{ $slot }}</span>
                    @forelse ($mine->get($slot, []) as $a)
                        @include('admin.day-job')
                    @empty
                        <span class="muted">{{ $away || ! $m->is_active ? 'Off' : 'Free' }}</span>
                    @endforelse
                </div>
            @endforeach
        </div>
    @empty
        <p>No mechanics yet. <a href="{{ route('admin.dashboard', ['tab' => 'mechanics']) }}">Add a mechanic</a></p>
    @endforelse
</div>
{{-- Bookings from older versions can lack a time. --}}
@php($untimed = $jobs->flatten(1)->reject(fn ($a) => isset(Appointment::TIME_SLOTS[$a->time_slot])))
@if ($untimed->isNotEmpty())
    <h2>Time not set</h2>
    @foreach ($untimed as $a)<div class="cell">@include('admin.day-job')</div>@endforeach
@endif
@include('admin.dialogs')
