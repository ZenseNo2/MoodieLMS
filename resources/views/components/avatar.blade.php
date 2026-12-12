@props(['user', 'size' => 'h-9 w-9', 'text' => 'text-[13px]'])
@if ($user->avatarUrl())
    <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}" {{ $attributes->merge(['class' => "$size shrink-0 rounded-full object-cover"]) }}>
@else
    <span {{ $attributes->merge(['class' => "$size $text shrink-0 inline-flex items-center justify-center rounded-full bg-ios-fill font-semibold text-ios-secondary"]) }}>{{ $user->initials() }}</span>
@endif
