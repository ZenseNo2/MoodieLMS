@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ $siteName }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col items-center justify-center px-4 py-10">
    <div class="w-full max-w-sm">
        <div class="mb-6 flex flex-col items-center gap-3 text-center">
            @if ($siteLogo)
                <img src="{{ $siteLogo }}" alt="" class="h-14 w-14 rounded-xl object-cover">
            @else
                <span class="flex h-14 w-14 items-center justify-center rounded-xl bg-ios-blue text-2xl font-bold text-white">{{ mb_substr($siteName, 0, 1) }}</span>
            @endif
            <h1 class="text-[28px] font-bold tracking-tight">{{ $siteName }}</h1>
        </div>

        <x-flash />
        {{ $slot }}

        <div class="mt-6 flex justify-center">
            <x-locale-switch />
        </div>
    </div>
</body>
</html>
