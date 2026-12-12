@props(['icon' => 'list', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center px-6 py-10 text-center']) }}>
    <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-ios-fill text-ios-tertiary">
        <x-icon :name="$icon" class="h-6 w-6" />
    </span>
    <p class="text-[15px] font-semibold">{{ $title }}</p>
    @if ($text)
        <p class="mt-1 max-w-sm text-[14px] text-ios-secondary">{{ $text }}</p>
    @endif
    {{ $slot }}
</div>
