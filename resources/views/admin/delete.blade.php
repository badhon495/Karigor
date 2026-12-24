<form method="POST" action="{{ url($action) }}" data-confirm="{{ $confirm }}">
    @csrf @method('DELETE')
    <button class="text-button danger">Delete<span class="sr"> {{ $what }}</span></button>
</form>
