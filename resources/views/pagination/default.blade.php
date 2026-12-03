{{-- Page links for every list. Styled here, so it looks the same on the public site, youth portal and admin, whatever CSS build is deployed. --}}
@if ($paginator->hasPages())
<nav class="pager" role="navigation" aria-label="Pages">
    <p class="pager-summary">
        @if ($paginator->firstItem())
            Showing <strong>{{ number_format($paginator->firstItem()) }}</strong>–<strong>{{ number_format($paginator->lastItem()) }}</strong> of <strong>{{ number_format($paginator->total()) }}</strong>
        @else
            Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}
        @endif
    </p>
    <ul class="pager-links">
        @if ($paginator->onFirstPage())
            <li><span class="pager-link is-disabled" aria-disabled="true"><i class="fas fa-chevron-left" aria-hidden="true"></i> <span class="pager-word">Previous</span></span></li>
        @else
            <li><a class="pager-link" href="{{ $paginator->previousPageUrl() }}" rel="prev"><i class="fas fa-chevron-left" aria-hidden="true"></i> <span class="pager-word">Previous</span></a></li>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <li><span class="pager-gap" aria-hidden="true">{{ $element }}</span></li>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <li><span class="pager-link is-current" aria-current="page">{{ $page }}</span></li>
                    @else
                        <li><a class="pager-link" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a></li>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <li><a class="pager-link" href="{{ $paginator->nextPageUrl() }}" rel="next"><span class="pager-word">Next</span> <i class="fas fa-chevron-right" aria-hidden="true"></i></a></li>
        @else
            <li><span class="pager-link is-disabled" aria-disabled="true"><span class="pager-word">Next</span> <i class="fas fa-chevron-right" aria-hidden="true"></i></span></li>
        @endif
    </ul>
</nav>
@include('pagination.styles')
@endif
