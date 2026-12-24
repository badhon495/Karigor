@extends('layouts.app')
@section('title', 'Car '.$job->car_license)

@section('content')
<div class="wrap page">
    <h1>{{ $job->car_license }}</h1>
    <p class="lead">@if ($job->car_model){{ $job->car_model }}. @endif Engine {{ $job->car_engine }}. {{ $history->count() }} {{ Str::plural('job', $history->count()) }}, BDT {{ number_format($history->sum('price')) }} in total.</p>
    <p class="after-board"><a href="{{ route('admin.dashboard', ['date' => $job->appointment_date]) }}">Back to {{ Carbon\Carbon::parse($job->appointment_date)->format('j F') }}</a></p>
    <div class="scroll" tabindex="0" role="region" aria-label="Service history table">
        <table>
            <thead><tr><th>Date</th><th>Mechanic</th><th>Customer</th><th>Problem</th><th>Work done</th><th>Status</th><th>Charge</th><th><span class="sr">Actions</span></th></tr></thead>
            <tbody>
                @foreach ($history as $a)
                    <tr>
                        <td data-label="Date">{{ Carbon\Carbon::parse($a->appointment_date)->format('D j M Y') }}</td>
                        <td data-label="Mechanic">{{ $a->mechanic->name }}</td>
                        <td data-label="Customer">{{ $a->name }}</td>
                        <td data-label="Problem" class="problem">{{ $a->problem ?? 'Not given' }}</td>
                        <td data-label="Work done" class="problem">{{ $a->work_done ?? 'Not recorded' }}</td>
                        <td data-label="Status">{{ App\Models\Appointment::STATUSES[$a->status] }}</td>
                        <td data-label="Charge">{{ $a->price === null ? 'Not set' : 'BDT '.number_format($a->price) }}</td>
                        <td class="actions"><a href="{{ url('/admin/visit/'.$a->id) }}">{{ $a->price === null ? 'Visit' : 'Invoice' }}<span class="sr"> {{ $a->appointment_date }}</span></a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
