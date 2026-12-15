@if ($paginator->hasPages())
    <nav class="pager">
        @if ($paginator->onFirstPage())
            <span class="button disabled">&larr; {{ __('pagination.previous') }}</span>
        @else
            <a class="button" href="{{ $paginator->previousPageUrl() }}">&larr; {{ __('pagination.previous') }}</a>
        @endif
        <span class="muted small">{{ __('app.pager', ['page' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
        @if ($paginator->hasMorePages())
            <a class="button" href="{{ $paginator->nextPageUrl() }}">{{ __('pagination.next') }} &rarr;</a>
        @else
            <span class="button disabled">{{ __('pagination.next') }} &rarr;</span>
        @endif
    </nav>
@endif
