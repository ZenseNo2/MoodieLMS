<x-layouts.app :title="__('Notifications')">
    <x-page-header :title="__('Notifications')">
        <x-slot:actions>
            @if (auth()->user()->unreadNotifications()->exists())
                <form method="POST" action="{{ route('notifications.readAll') }}">
                    @csrf
                    <button class="btn btn-secondary btn-sm"><x-icon name="check" class="h-4 w-4" /> {{ __('Mark all as read') }}</button>
                </form>
            @endif
        </x-slot:actions>
    </x-page-header>

    @php
        $icons = ['material' => ['file', 'bg-ios-blue/10 text-ios-blue'], 'assignment' => ['clock', 'bg-ios-indigo/10 text-ios-indigo'],
                  'quiz' => ['list', 'bg-ios-orange/15 text-ios-orange'],
                  'grade' => ['check', 'bg-ios-green/15 text-ios-green'], 'announcement' => ['megaphone', 'bg-ios-orange/15 text-ios-orange']];
    @endphp

    <div class="card overflow-hidden">
        @forelse ($notifications as $notification)
            @php
                $data = $notification->data;
                [$icon, $tone] = $icons[$data['kind'] ?? ''] ?? ['bell', 'bg-ios-fill text-ios-secondary'];
            @endphp
            <a href="{{ route('notifications.open', $notification->id) }}" @class(['list-row list-row-link items-start', 'bg-ios-blue/[0.04]' => ! $notification->read_at])>
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-md {{ $tone }}"><x-icon :name="$icon" class="h-4 w-4" /></span>
                <div class="min-w-0 flex-1">
                    <p @class(['text-[15px]', 'font-semibold' => ! $notification->read_at])>{{ __($data['title_key'] ?? 'Notification', $data['title_params'] ?? []) }}</p>
                    <p class="text-[13px] text-ios-secondary">{{ $data['course_name'] ?? '' }} · {{ $notification->created_at->diffForHumans() }}</p>
                </div>
                @unless ($notification->read_at)
                    <span class="mt-2 h-2.5 w-2.5 shrink-0 rounded-full bg-ios-blue" title="{{ __('Unread') }}"></span>
                @endunless
            </a>
        @empty
            <x-empty icon="bell" :title="__('You are all caught up')" :text="__('New materials, assignments, grades and announcements will show up here.')" />
        @endforelse
    </div>

    {{ $notifications->links() }}
</x-layouts.app>
