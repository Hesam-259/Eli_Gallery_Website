@if ($paginator->hasPages())
    <nav aria-label="صفحه‌بندی" class="flex items-center justify-center gap-1.5 mt-10 flex-wrap">
        @if ($paginator->onFirstPage())
            <span class="btn btn-sm btn-soft opacity-40" aria-disabled="true">قبلی</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn btn-sm btn-soft">قبلی</a>
        @endif

        @php
            $start = max(1, $paginator->currentPage() - 2);
            $end = min($paginator->lastPage(), $paginator->currentPage() + 2);
        @endphp
        @if ($start > 1)
            <a href="{{ $paginator->url(1) }}" class="btn btn-sm btn-soft ltr-num">۱</a>
            @if ($start > 2)<span class="muted px-1">…</span>@endif
        @endif
        @for ($page = $start; $page <= $end; $page++)
            @if ($page === $paginator->currentPage())
                <span class="btn btn-sm btn-primary ltr-num" aria-current="page">{{ \App\Support\Persian::digits($page) }}</span>
            @else
                <a href="{{ $paginator->url($page) }}" class="btn btn-sm btn-soft ltr-num" aria-label="صفحه {{ $page }}">{{ \App\Support\Persian::digits($page) }}</a>
            @endif
        @endfor
        @if ($end < $paginator->lastPage())
            @if ($end < $paginator->lastPage() - 1)<span class="muted px-1">…</span>@endif
            <a href="{{ $paginator->url($paginator->lastPage()) }}" class="btn btn-sm btn-soft ltr-num">{{ \App\Support\Persian::digits($paginator->lastPage()) }}</a>
        @endif

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn btn-sm btn-soft">بعدی</a>
        @else
            <span class="btn btn-sm btn-soft opacity-40" aria-disabled="true">بعدی</span>
        @endif
    </nav>
@endif
