@props(['title', 'subtitle' => null, 'back' => null])
<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="mb-1 inline-flex items-center gap-0.5 text-[15px] text-ios-blue hover:underline">
                <x-icon name="chevron-left" class="h-4 w-4" /> {{ __('Back') }}
            </a>
        @endif
        <h1 class="text-[28px] leading-tight font-bold tracking-tight sm:text-[32px]">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1 text-[15px] text-ios-secondary">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
