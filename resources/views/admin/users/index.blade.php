<x-layouts.app :title="__('Users')">
    <x-page-header :title="__('Users')" :subtitle="__('Students, lecturers and admins')">
        <x-slot:actions>
            <a href="{{ route('admin.users.import') }}" class="btn btn-secondary"><x-icon name="upload" class="h-4 w-4" /> {{ __('Import CSV') }}</a>
            <a href="{{ route('admin.users.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> {{ __('New user') }}</a>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <div class="relative min-w-56 flex-1">
            <x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-ios-tertiary" />
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search name, NRP/NIP or email') }}" class="input pl-9">
        </div>
        <select name="role" class="input w-auto" onchange="this.form.submit()">
            <option value="">{{ __('All roles') }}</option>
            @foreach (\App\Models\User::ROLES as $r)
                <option value="{{ $r }}" @selected($role === $r)>{{ __(ucfirst($r)) }}</option>
            @endforeach
        </select>
        <select name="status" class="input w-auto" onchange="this.form.submit()">
            <option value="">{{ __('Any status') }}</option>
            <option value="active" @selected($status === 'active')>{{ __('Active') }}</option>
            <option value="inactive" @selected($status === 'inactive')>{{ __('Deactivated') }}</option>
        </select>
        <button class="btn btn-secondary">{{ __('Search') }}</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('Name') }}</th>
                    <th>{{ __('NRP / NIP') }}</th>
                    <th class="hidden md:table-cell">{{ __('Email') }}</th>
                    <th>{{ __('Role') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="text-right">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $u)
                    <tr @class(['opacity-60' => ! $u->is_active])>
                        <td>
                            <div class="flex items-center gap-2.5">
                                <x-avatar :user="$u" size="h-8 w-8" text="text-[12px]" />
                                <span class="font-medium">{{ $u->name }}</span>
                            </div>
                        </td>
                        <td class="tabular-nums">{{ $u->nrp_nip }}</td>
                        <td class="hidden text-ios-secondary md:table-cell">{{ $u->email ?? '–' }}</td>
                        <td>
                            <span @class(['badge', 'badge-gray' => $u->isAdmin(), 'badge-indigo' => $u->isLecturer(), 'badge-blue' => $u->isStudent()])>{{ $u->roleLabel() }}</span>
                        </td>
                        <td>
                            @if ($u->is_active)
                                <span class="badge badge-green">{{ __('Active') }}</span>
                            @else
                                <span class="badge badge-red">{{ __('Deactivated') }}</span>
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <a href="{{ route('admin.users.edit', $u) }}" class="btn btn-plain btn-sm">{{ __('Edit') }}</a>
                            @unless ($u->is(auth()->user()))
                                <form method="POST" action="{{ route('admin.users.toggle', $u) }}" class="inline"
                                      data-confirm="{{ $u->is_active ? __('Deactivate :name? They will be signed out.', ['name' => $u->name]) : __('Activate :name?', ['name' => $u->name]) }}">
                                    @csrf
                                    <button @class(['btn btn-plain btn-sm', 'text-ios-red' => $u->is_active])>{{ $u->is_active ? __('Deactivate') : __('Activate') }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="users" :title="__('No users found')" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $users->links() }}
</x-layouts.app>
