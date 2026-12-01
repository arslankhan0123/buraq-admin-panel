@if ($paginator->hasPages() || $paginator->total() > 0)
<nav class="pagination" aria-label="Pagination">
    <span class="info">Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }}</span>
    @if ($paginator->hasPages())
        @if ($paginator->onFirstPage())
            <span class="page disabled"><x-icon name="arrow-left" style="width:15px;height:15px" /></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous"><x-icon name="arrow-left" style="width:15px;height:15px" /></a>
        @endif
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="page disabled">{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="page current">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next"><x-icon name="arrow-right" style="width:15px;height:15px" /></a>
        @else
            <span class="page disabled"><x-icon name="arrow-right" style="width:15px;height:15px" /></span>
        @endif
    @endif
</nav>
@endif
