<p>To block someone, choose Block next to one of their appointments. You can still book for them while you are logged in here.</p>
<div class="scroll">
    <table>
        <thead><tr><th>Name given</th><th>Blocked</th><th>Until</th><th><span class="sr">Actions</span></th></tr></thead>
        <tbody>
            @forelse ($blocks as $b)
                <tr>
                    <td data-label="Name given">{{ $b->note }}</td>
                    <td data-label="Blocked">{{ $b->type === 'phone' ? 'Phone '.$b->value : 'Internet connection' }}</td>
                    <td data-label="Until">{{ $b->expires_at?->format('j M Y') ?? 'You unblock it' }}</td>
                    <td class="actions">
                        <form method="POST" action="{{ url('/admin/block/'.$b->id) }}">
                            @csrf @method('DELETE')
                            <button class="text-button">Unblock<span class="sr"> {{ $b->type }} of {{ $b->note }}</span></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">Nobody is blocked.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
