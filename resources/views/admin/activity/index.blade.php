<x-layouts.app :title="__('Activity log')">
    <x-page-header :title="__('Activity log')" :subtitle="__('Logins, submissions and admin actions')" />

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <div class="relative min-w-56 flex-1">
            <x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-ios-tertiary" />
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search user or description') }}" class="input pl-9">
        </div>
        <select name="action" class="input w-auto" onchange="this.form.submit()">
            <option value="">{{ __('All actions') }}</option>
            @foreach ($groups as $group)
                <option value="{{ $group }}" @selected($action === $group)>{{ $group }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary">{{ __('Search') }}</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('Time') }} (WIB)</th>
                    <th>{{ __('User') }}</th>
                    <th>{{ __('Action') }}</th>
                    <th>{{ __('Description') }}</th>
                    <th class="hidden lg:table-cell">IP</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="whitespace-nowrap text-ios-secondary tabular-nums">{{ local_time($log->created_at, 'j M Y H:i:s') }}</td>
                        <td class="whitespace-nowrap">
                            @if ($log->user)
                                <span class="font-medium">{{ $log->user->name }}</span>
                                <span class="block text-[12px] text-ios-tertiary">{{ $log->user->nrp_nip }}</span>
                            @else
                                <span class="text-ios-tertiary">{{ __('System') }}</span>
                            @endif
                        </td>
                        <td><code class="rounded bg-ios-fill-soft px-1.5 py-0.5 text-[12px]">{{ $log->action }}</code></td>
                        <td class="text-ios-secondary">{{ $log->description }}</td>
                        <td class="hidden text-[12px] text-ios-tertiary lg:table-cell">{{ $log->ip_address }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="list" :title="__('No activity yet')" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $logs->links() }}
</x-layouts.app>
