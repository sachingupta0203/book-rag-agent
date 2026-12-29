@if ($paginator->hasPages())
    <ul class="pagination">
        @if (! $paginator->onFirstPage())
            <li><a href="{{ $paginator->previousPageUrl() }}">Previous</a></li>
        @endif
        <li class="muted" style="padding:2px 6px">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</li>
        @if ($paginator->hasMorePages())
            <li><a href="{{ $paginator->nextPageUrl() }}">Next</a></li>
        @endif
    </ul>
@endif
