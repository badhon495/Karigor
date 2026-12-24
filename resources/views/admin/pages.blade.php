@if ($rows->hasPages())
    <nav class="pages" aria-label="Pages">
        @if ($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}" rel="prev">Previous</a>@endif
        <span>Page {{ $rows->currentPage() }}</span>
        @if ($rows->hasMorePages())<a href="{{ $rows->nextPageUrl() }}" rel="next">Next</a>@endif
    </nav>
@endif
