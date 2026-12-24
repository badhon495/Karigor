@use('App\Models\Appointment')
<p><strong>{{ $a->name }}</strong><br><a href="{{ url('/admin/car/'.$a->id) }}">{{ $a->car_license }}</a>@if ($a->car_model)<br>{{ $a->car_model }}@endif</p>
@if ($a->problem)<p>{{ $a->problem }}</p>@endif
<p class="status {{ $a->status }}">{{ Appointment::STATUSES[$a->status] }}@if ($a->price !== null), BDT {{ number_format($a->price) }}@endif</p>
<p class="cell-actions no-print">@include('admin.job-buttons', ['a' => $a])</p>
