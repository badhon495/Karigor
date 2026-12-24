<div class="scroll" tabindex="0" role="region" aria-label="Admin changes table">
    <table>
        <thead><tr><th>When</th><th>Admin</th><th>Change</th></tr></thead>
        <tbody>
            @forelse ($log as $entry)
                <tr>
                    <td data-label="When">{{ $entry->created_at->format('j M Y, g:i A') }}</td>
                    <td data-label="Admin">{{ $entry->admin_name }}</td>
                    <td data-label="Change" class="prose">{{ $entry->action }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No changes yet. Anything an admin moves, edits or deletes is listed here.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@include('admin.pages', ['rows' => $log])
