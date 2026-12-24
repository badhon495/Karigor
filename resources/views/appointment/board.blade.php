{{-- Needs $mechanics and $date. $mode: 'many' picks one mechanic per time, 'one' picks a single time, none gives links. --}}
@php
    $mode ??= null;
    $needs ??= [];
    $closure = App\Models\DayOff::closure($date);
    $fits = fn ($m) => ! $needs || array_intersect($m->services(), $needs);
@endphp
<div class="board" id="board">
    @if ($closure)
        <p class="notice">{{ $closure->reason ? 'Closed that day: '.$closure->reason.'. Choose another date.' : 'The workshop is closed that day. Choose another date.' }}</p>
    @else
    @forelse ($mechanics as $m)
        <div class="board-row" role="group" aria-label="{{ $m->name }}" data-services="{{ implode(' ', $m->services()) }}" @if (! $fits($m)) hidden @endif>
            <div class="who">
                @if ($m->photo)<img src="{{ url('/mechanic-photo/'.$m->id) }}?v={{ $m->photo->updated_at->timestamp }}" alt="" width="44" height="44" loading="lazy">@endif
                <p><strong>{{ $m->name }}</strong> <span>{{ $m->specialty ?? 'General' }}@if ($m->experience), {{ $m->experience }} {{ Str::plural('year', $m->experience) }}@endif</span>
                    @if ($m->is_off)<span class="tag">Not working that day</span>@endif</p>
            </div>
            @foreach (App\Models\Appointment::TIME_SLOTS as $slot => $hour)
                @php($short = str_replace([':00', ' – '], ['', '–'], $slot))
                @if (! in_array($slot, $m->open_slots))
                    <span class="slot taken"><s>{{ $short }}</s><span class="sr"> not available</span></span>
                @elseif ($mode)
                    <label class="slot">
                        @if ($mode === 'one')
                            <input class="sr" type="radio" name="pick" value="{{ $hour }}-{{ $m->id }}" data-hour="{{ $hour }}" data-who="{{ $m->name }}" required @checked($pick === $hour.'-'.$m->id)>
                        @else
                            <input class="sr" type="radio" name="slots[{{ $hour }}]" value="{{ $m->id }}" data-hour="{{ $hour }}" data-who="{{ $m->name }}" @checked(($chosen[$hour] ?? null) == $m->id)>
                        @endif
                        <span class="sr">{{ $m->name }}, </span>{{ $short }}
                    </label>
                @else
                    <a class="slot" href="{{ url('/book-appointment') }}?{{ http_build_query(['date' => $date, 'slots' => [$hour => $m->id]]) }}">{{ $short }}<span class="sr">, book {{ $m->name }}</span></a>
                @endif
            @endforeach
        </div>
    @empty
        <p>No mechanics are listed yet. <a href="{{ url('/contact-admin') }}">Contact the workshop</a></p>
    @endforelse
    <p id="no-match" role="status" @if ($mechanics->isEmpty() || $mechanics->contains($fits)) hidden @endif>No mechanic is listed for what you ticked. Untick it to see everyone.</p>
    @endif
</div>
