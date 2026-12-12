<x-layouts.app :title="__('Edit user')">
    <x-page-header :title="$user->name" :subtitle="$user->nrp_nip.' · '.__('Last login').': '.($user->last_login_at ? local_time($user->last_login_at) : __('never'))" :back="route('admin.users.index')" />
    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="card card-body max-w-2xl">
        @method('PUT')
        @include('admin.users._form')
    </form>
</x-layouts.app>
