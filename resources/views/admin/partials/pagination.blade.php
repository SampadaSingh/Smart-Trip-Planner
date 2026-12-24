{{-- Compact admin pagination for length-aware and simple paginators. --}}
@if ($paginator->hasPages())
    <nav class="admin-pager" role="navigation" aria-label="Pagination">
        <p class="admin-pager-info">
            @if (method_exists($paginator, 'total'))
                Showing {{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }}
            @else
                Page {{ $paginator->currentPage() }}
            @endif
        </p>
        <ul>
            <li>
                @if ($paginator->onFirstPage())
                    <span class="admin-pager-link is-disabled" aria-disabled="true" aria-label="Previous page"><x-admin.icon name="chevron-right" size="16" class="admin-flip" /></span>
                @else
                    <a class="admin-pager-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page"><x-admin.icon name="chevron-right" size="16" class="admin-flip" /></a>
                @endif
            </li>
            @isset($elements)
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li><span class="admin-pager-link is-gap" aria-hidden="true">{{ $element }}</span></li>
                    @elseif (is_array($element))
                        @foreach ($element as $page => $url)
                            <li>
                                @if ($page == $paginator->currentPage())
                                    <span class="admin-pager-link is-current" aria-current="page">{{ $page }}</span>
                                @else
                                    <a class="admin-pager-link" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                                @endif
                            </li>
                        @endforeach
                    @endif
                @endforeach
            @endisset
            <li>
                @if ($paginator->hasMorePages())
                    <a class="admin-pager-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page"><x-admin.icon name="chevron-right" size="16" /></a>
                @else
                    <span class="admin-pager-link is-disabled" aria-disabled="true" aria-label="Next page"><x-admin.icon name="chevron-right" size="16" /></span>
                @endif
            </li>
        </ul>
    </nav>
@endif
