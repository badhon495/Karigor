<div class="manage">
    <div class="scroll">
        <table>
            <thead><tr><th>Who</th><th>First day</th><th>Last day</th><th>Reason</th><th><span class="sr">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($daysOff as $d)
                    @php($who = $d->mechanic->name ?? 'Whole workshop')
                    <tr>
                        <td data-label="Who">{{ $who }}</td>
                        <td data-label="First day">{{ Carbon\Carbon::parse($d->starts_on)->format('D j M Y') }}</td>
                        <td data-label="Last day">{{ Carbon\Carbon::parse($d->ends_on)->format('D j M Y') }}</td>
                        <td data-label="Reason">{{ $d->reason ?? 'Not given' }}</td>
                        <td class="actions">@include('admin.delete', ['action' => '/admin/days-off/'.$d->id, 'what' => 'days off for '.$who, 'confirm' => "Delete these days off for {$who}? Customers can book them again."])</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No days off planned.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <form method="POST" action="{{ url('/admin/days-off') }}">
        @csrf
        <h2>Add days off</h2>
        <x-field name="mechanic_id" label="Who" type="select" :required="false">
            <option value="">Whole workshop</option>
            @foreach ($mechanics as $m)<option value="{{ $m->id }}" @selected(old('mechanic_id') == $m->id)>{{ $m->name }}</option>@endforeach
        </x-field>
        <x-field name="starts_on" label="First day" type="date" :min="today()->toDateString()" :max="today()->addYear()->toDateString()" />
        <x-field name="ends_on" label="Last day" type="date" :min="today()->toDateString()" :max="today()->addYear()->toDateString()" />
        <x-field name="reason" label="Reason (optional)" hint="Customers see it only when the whole workshop is closed" maxlength="100" :required="false" />
        <button class="button">Save days off</button>
    </form>
</div>
