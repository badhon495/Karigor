<form method="POST" action="{{ $cancel }}" data-confirm="{{ $confirm }}">
    @csrf @method('DELETE')
    @foreach ($ids as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
    <button class="text-button danger">{{ $text }}<span class="sr"> {{ $for }}</span></button>
</form>
