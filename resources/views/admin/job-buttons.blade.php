<button type="button" class="text-button" data-job="{{ url('/admin/update-job/'.$a->id) }}"
    data-name="{{ $a->name }}" data-status="{{ $a->status }}" data-work="{{ $a->work_done }}" data-price="{{ $a->price }}">Update<span class="sr"> job for {{ $a->name }}</span></button>
<button type="button" class="text-button" data-reschedule="{{ url('/admin/update-appointment/'.$a->id) }}"
    data-name="{{ $a->name }}" data-date="{{ $a->appointment_date }}" data-mechanic="{{ $a->mechanic_id }}" data-slot="{{ $a->time_slot }}">Move<span class="sr"> appointment for {{ $a->name }}</span></button>
<a href="{{ url('/admin/visit/'.$a->id) }}">{{ $a->price === null ? 'Visit' : 'Invoice' }}<span class="sr"> for {{ $a->name }}</span></a>
@if ($a->status === 'booked')<a href="{{ url('/admin/block/'.$a->id) }}">Block<span class="sr"> {{ $a->name }}</span></a>@endif
