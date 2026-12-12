@if ($paginator->hasPages())
    <nav class="mt-4 flex items-center justify-between gap-2 text-[14px]" aria-label="{{ __('Pagination') }}">
        <p class="text-ios-secondary">
            {{ __('Showing :from–:to of :total', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}
        </p>
        <div class="flex gap-2">
            @if ($paginator->onFirstPage())
                <span class="btn btn-secondary btn-sm opacity-50">{{ __('Previous') }}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="btn btn-secondary btn-sm" rel="prev">{{ __('Previous') }}</a>
            @endif
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="btn btn-secondary btn-sm" rel="next">{{ __('Next') }}</a>
            @else
                <span class="btn btn-secondary btn-sm opacity-50">{{ __('Next') }}</span>
            @endif
        </div>
    </nav>
@endif
