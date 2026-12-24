@extends('layouts.app')
@section('title', $tabs[$tab])

@section('content')
<div class="wrap page">
    <h1>{{ $tab === 'day' ? Carbon\Carbon::parse($date)->format('l j F Y') : $tabs[$tab] }}</h1>

    <nav class="tabs" aria-label="Admin">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('admin.dashboard', $key === 'day' ? [] : ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if (session('success'))<p class="notice good" role="status">{{ session('success') }}</p>@endif
    @if (session('error'))<p class="notice bad" role="alert">{{ session('error') }}</p>@endif

    @if (in_array($tab, ['day', 'appointments']) && $errors->any())<p class="notice bad" role="alert">{{ $errors->first() }}</p>@endif

    @if (in_array($tab, ['day', 'days-off', 'blocked', 'log']))
        @include('admin.tabs.'.$tab)
    @elseif ($tab === 'appointments')
        <div class="filters">
            <nav aria-label="Appointments by date">
                <a href="{{ route('admin.dashboard', ['tab' => 'appointments']) }}" @if (! $past && $search === '') aria-current="page" @endif>Upcoming</a>
                <a href="{{ route('admin.dashboard', ['tab' => 'appointments', 'when' => 'past']) }}" @if ($past && $search === '') aria-current="page" @endif>Past</a>
            </nav>
            <form role="search">
                <input type="hidden" name="tab" value="appointments">
                <label class="sr" for="q">Search by name, phone or licence</label>
                <input type="search" id="q" name="q" maxlength="100" value="{{ $search }}" placeholder="Name, phone or licence">
                <button class="button">Search</button>
            </form>
        </div>
        <div class="scroll" tabindex="0" role="region" aria-label="Appointments table">
            <table>
                <thead><tr><th>Date</th><th>Time</th><th>Mechanic</th><th>Customer</th><th>Car</th><th>To look at</th><th><span class="sr">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($appointments as $a)
                        <tr>
                            <td data-label="Date">{{ Carbon\Carbon::parse($a->appointment_date)->format('D j M Y') }}</td>
                            <td data-label="Time">{{ $a->time_slot ?? 'Not set' }}</td>
                            <td data-label="Mechanic">{{ $a->mechanic->name }}</td>
                            <td data-label="Customer"><span>{{ $a->name }}<br><a href="tel:{{ $a->phone }}">{{ $a->phone }}</a></span></td>
                            <td data-label="Car"><span><a href="{{ url('/admin/car/'.$a->id) }}">{{ $a->car_license }}</a><br><span class="muted">@if ($a->car_model){{ $a->car_model }}<br>@endif{{ $a->car_engine }}</span></span></td>
                            <td class="problem" data-label="To look at"><span>{{ $a->problem ?? 'Not given' }}@if ($a->status !== 'booked')<br><span class="status {{ $a->status }}">{{ App\Models\Appointment::STATUSES[$a->status] }}</span>@endif</span></td>
                            <td class="actions">
                                @include('admin.job-buttons', ['a' => $a])
                                @include('admin.delete', ['action' => '/admin/delete-appointment/'.$a->id, 'what' => 'appointment for '.$a->name, 'confirm' => "Delete the appointment for {$a->name}?"])
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7">{{ $search !== '' ? "Nothing matches “{$search}”." : ($past ? 'No past appointments.' : 'No upcoming appointments.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.pages', ['rows' => $appointments])

        @include('admin.dialogs')
    @elseif ($tab === 'issues')
        <div class="scroll" tabindex="0" role="region" aria-label="Customer issues table">
            <table>
                <thead><tr><th>Sent</th><th>Name</th><th>Phone</th><th>About</th><th>What happened</th><th><span class="sr">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($issues as $issue)
                        <tr>
                            <td data-label="Sent">{{ $issue->created_at->format('j M Y, g:i A') }}</td>
                            <td data-label="Name">{{ $issue->user_name }}</td>
                            <td data-label="Phone"><a href="tel:{{ $issue->phone }}">{{ $issue->phone }}</a></td>
                            <td data-label="About">{{ $issue->problem_type }}</td>
                            <td data-label="What happened" class="prose">{{ $issue->problem_description }}</td>
                            <td class="actions">
                                @if ($issue->resolved_at)Resolved {{ $issue->resolved_at->format('j M') }}@endif
                                <form method="POST" action="{{ url('/admin/resolve-issue/'.$issue->id) }}">
                                    @csrf @method('PUT')
                                    <button class="text-button" name="resolved" value="{{ $issue->resolved_at ? 0 : 1 }}">{{ $issue->resolved_at ? 'Reopen' : 'Mark resolved' }}<span class="sr">, issue from {{ $issue->user_name }}</span></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No customer issues.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.pages', ['rows' => $issues])
    @elseif ($tab === 'mechanics')
        <div class="manage">
            <div class="scroll">
                <table>
                    <thead><tr><th>Name</th><th>Specialty</th><th>Experience</th><th><span class="sr">Actions</span></th></tr></thead>
                    <tbody>
                        @forelse ($mechanics as $m)
                            <tr>
                                <td data-label="Name">{{ $m->name }}</td>
                                <td data-label="Specialty">{{ $m->specialty ?? 'Not set' }}</td>
                                <td data-label="Experience">{{ is_null($m->experience) ? 'Not set' : $m->experience.' '.Str::plural('year', $m->experience) }}</td>
                                <td class="actions">
                                    @unless ($m->is_active)Not taking bookings @endunless
                                    <form method="POST" action="{{ url('/admin/update-mechanic/'.$m->id) }}">
                                        @csrf @method('PUT')
                                        <button class="text-button" name="is_active" value="{{ $m->is_active ? 0 : 1 }}">{{ $m->is_active ? 'Stop bookings' : 'Allow bookings' }}<span class="sr"> for {{ $m->name }}</span></button>
                                    </form>
                                    <a href="{{ url('/admin/mechanic/'.$m->id) }}">Edit<span class="sr"> {{ $m->name }}</span></a>
                                    @unless ($m->appointments_exists)
                                        @include('admin.delete', ['action' => '/admin/delete-mechanic/'.$m->id, 'what' => $m->name, 'confirm' => "Delete {$m->name}?"])
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4">No mechanics yet. Customers cannot book until you add one.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form method="POST" action="{{ url('/admin/add-mechanic') }}" enctype="multipart/form-data">
                @csrf
                <h2>Add a mechanic</h2>
                @include('admin.mechanic-fields')
                <button class="button">Add mechanic</button>
            </form>
        </div>
    @else
        <div class="manage">
            <div class="scroll">
                <table>
                    <thead><tr><th>Name</th><th>Email</th><th><span class="sr">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($admins as $admin)
                            <tr>
                                <td data-label="Name">{{ $admin->name }}</td>
                                <td data-label="Email">{{ $admin->email }}</td>
                                <td class="actions">
                                    @if ($admin->id === session('admin_id'))<a href="{{ url('/admin/profile') }}">Edit your profile</a> @else
                                        @include('admin.delete', ['action' => '/admin/delete-admin/'.$admin->id, 'what' => $admin->name, 'confirm' => "Delete admin {$admin->name}?"])
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <form method="POST" action="{{ url('/admin/add-admin') }}">
                @csrf
                <h2>Add an admin</h2>
                <x-field name="name" label="Name" minlength="2" maxlength="60" autocomplete="off" />
                <x-field name="email" label="Email" maxlength="100" type="email" autocomplete="off" />
                <x-field name="password" label="Password" minlength="8" maxlength="72" type="password" hint="At least 8 characters" autocomplete="new-password" />
                <x-field name="password_confirmation" label="Password again" minlength="8" maxlength="72" type="password" autocomplete="new-password" />
                <button class="button">Add admin</button>
            </form>
        </div>
    @endif
</div>
@endsection
