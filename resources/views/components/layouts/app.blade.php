@props(['title' => null])
@php
    $user = auth()->user();
    $nav = [
        ['route' => 'dashboard', 'match' => 'dashboard', 'label' => __('Dashboard'), 'icon' => 'home'],
        ['route' => 'courses.index', 'match' => 'courses.*', 'label' => __('Courses'), 'icon' => 'book'],
    ];
    $adminNav = [
        ['route' => 'admin.users.index', 'match' => 'admin.users.*', 'label' => __('Users'), 'icon' => 'users'],
        ['route' => 'admin.activity.index', 'match' => 'admin.activity.*', 'label' => __('Activity log'), 'icon' => 'list'],
        ['route' => 'admin.settings.edit', 'match' => 'admin.settings.*', 'label' => __('Site settings'), 'icon' => 'cog'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ $siteName }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $head ?? '' }}
</head>
<body class="min-h-screen pb-20 sm:pb-0">
    {{-- Top bar --}}
    <header class="sticky top-0 z-30 border-b border-ios-separator/70 bg-white/80 backdrop-blur-xl">
        <div class="mx-auto flex h-14 max-w-6xl items-center gap-4 px-4">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2 font-semibold tracking-tight">
                @if ($siteLogo)
                    <img src="{{ $siteLogo }}" alt="" class="h-7 w-7 rounded-md object-cover">
                @else
                    <span class="flex h-7 w-7 items-center justify-center rounded-md bg-ios-blue text-[15px] font-bold text-white">{{ mb_substr($siteName, 0, 1) }}</span>
                @endif
                <span class="text-[17px]">{{ $siteName }}</span>
            </a>

            <nav class="hidden items-center gap-1 sm:flex">
                @foreach ($nav as $item)
                    <a href="{{ route($item['route']) }}" @class(['nav-link', 'is-active' => request()->routeIs($item['match'])])>{{ $item['label'] }}</a>
                @endforeach
                @if ($user->isAdmin())
                    <div class="relative">
                        <button type="button" data-dropdown="admin-menu" aria-expanded="false"
                                @class(['nav-link inline-flex items-center gap-1', 'is-active' => request()->routeIs('admin.*')])>
                            {{ __('Admin') }} <x-icon name="chevron-right" class="h-3.5 w-3.5 rotate-90" />
                        </button>
                        <div id="admin-menu" data-dropdown-panel hidden class="dropdown-panel left-0 right-auto w-56">
                            @foreach ($adminNav as $item)
                                <a href="{{ route($item['route']) }}" class="dropdown-item"><x-icon :name="$item['icon']" class="h-4 w-4 text-ios-secondary" /> {{ $item['label'] }}</a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </nav>

            <div class="ml-auto flex items-center gap-2">
                <x-locale-switch class="hidden sm:inline-flex" />

                <a href="{{ route('notifications.index') }}" class="relative rounded-ios-sm p-2 text-ios-secondary hover:bg-ios-fill-soft" title="{{ __('Notifications') }}">
                    <x-icon name="bell" />
                    @if ($unreadNotifications > 0)
                        <span class="count-pill absolute -top-0.5 -right-0.5">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
                    @endif
                </a>

                <div class="relative">
                    <button type="button" data-dropdown="user-menu" aria-expanded="false" class="flex items-center gap-2 rounded-ios-sm p-1 hover:bg-ios-fill-soft">
                        <x-avatar :user="$user" size="h-8 w-8" />
                    </button>
                    <div id="user-menu" data-dropdown-panel hidden class="dropdown-panel">
                        <div class="border-b border-ios-separator/70 px-4 py-3">
                            <p class="truncate text-[15px] font-semibold">{{ $user->name }}</p>
                            <p class="text-[12px] text-ios-secondary">{{ $user->nrp_nip }} · {{ $user->roleLabel() }}</p>
                        </div>
                        <a href="{{ route('profile.edit') }}" class="dropdown-item"><x-icon name="user" class="h-4 w-4 text-ios-secondary" /> {{ __('Profile') }}</a>
                        <div class="px-4 py-2.5 sm:hidden"><x-locale-switch /></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="dropdown-item text-ios-red"><x-icon name="logout" class="h-4 w-4" /> {{ __('Log out') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-6 sm:py-8">
        <x-flash />
        {{ $slot }}
    </main>

    {{-- iOS-style tab bar on phones (G4) --}}
    <nav class="fixed inset-x-0 bottom-0 z-30 flex border-t border-ios-separator/70 bg-white/90 pb-[env(safe-area-inset-bottom)] backdrop-blur-xl sm:hidden">
        @foreach ($nav as $item)
            <a href="{{ route($item['route']) }}" @class(['tab-link', 'is-active' => request()->routeIs($item['match'])])>
                <x-icon :name="$item['icon']" class="h-6 w-6" /> {{ $item['label'] }}
            </a>
        @endforeach
        <a href="{{ route('notifications.index') }}" @class(['tab-link relative', 'is-active' => request()->routeIs('notifications.*')])>
            <x-icon name="bell" class="h-6 w-6" /> {{ __('Notifications') }}
        </a>
        @if ($user->isAdmin())
            <a href="{{ route('admin.users.index') }}" @class(['tab-link', 'is-active' => request()->routeIs('admin.*')])>
                <x-icon name="shield" class="h-6 w-6" /> {{ __('Admin') }}
            </a>
        @endif
        <a href="{{ route('profile.edit') }}" @class(['tab-link', 'is-active' => request()->routeIs('profile.*')])>
            <x-icon name="user" class="h-6 w-6" /> {{ __('Profile') }}
        </a>
    </nav>

    {{ $scripts ?? '' }}
</body>
</html>
