@if ($paginator->hasPages())
<nav class="pager" role="navigation" aria-label="Pages">
    <p class="pager-summary">Page {{ $paginator->currentPage() }}</p>
    <ul class="pager-links">
        @if ($paginator->onFirstPage())
            <li><span class="pager-link is-disabled" aria-disabled="true"><i class="fas fa-chevron-left" aria-hidden="true"></i> <span class="pager-word">Previous</span></span></li>
        @else
            <li><a class="pager-link" href="{{ $paginator->previousPageUrl() }}" rel="prev"><i class="fas fa-chevron-left" aria-hidden="true"></i> <span class="pager-word">Previous</span></a></li>
        @endif
        @if ($paginator->hasMorePages())
            <li><a class="pager-link" href="{{ $paginator->nextPageUrl() }}" rel="next"><span class="pager-word">Next</span> <i class="fas fa-chevron-right" aria-hidden="true"></i></a></li>
        @else
            <li><span class="pager-link is-disabled" aria-disabled="true"><span class="pager-word">Next</span> <i class="fas fa-chevron-right" aria-hidden="true"></i></span></li>
        @endif
    </ul>
</nav>
@include('pagination.styles')
@endif
