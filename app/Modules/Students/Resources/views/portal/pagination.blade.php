@if ($recordsPage->hasPages())
    <nav class="portal-pagination" aria-label="Record pages">
        @if ($recordsPage->previousPageUrl()) <a href="{{ $recordsPage->previousPageUrl() }}">Previous</a> @endif
        <span>Page {{ $recordsPage->currentPage() }} of {{ $recordsPage->lastPage() }}</span>
        @if ($recordsPage->nextPageUrl()) <a href="{{ $recordsPage->nextPageUrl() }}">Next</a> @endif
    </nav>
@endif
