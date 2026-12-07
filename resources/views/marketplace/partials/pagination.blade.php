@if($paginator->hasPages())
<nav class="market-pagination" aria-label="Pagination">
    @if(method_exists($paginator, 'total'))
        <p>Showing {{ number_format($paginator->firstItem() ?? 0) }} to {{ number_format($paginator->lastItem() ?? 0) }} of {{ number_format($paginator->total()) }} results</p>
    @endif
    <ul>
        @if($paginator->previousPageUrl())
            <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a></li>
        @endif
        @foreach($elements ?? [] as $element)
            @if(is_string($element))
                <li class="page-gap" aria-hidden="true">…</li>
            @else
                @foreach($element as $page => $url)
                    <li>
                        @if($page === $paginator->currentPage())
                            <span aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                        @endif
                    </li>
                @endforeach
            @endif
        @endforeach
        @if($paginator->nextPageUrl())
            <li><a href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a></li>
        @endif
    </ul>
</nav>
@endif
