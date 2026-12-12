<x-layouts.app :title="__('New user')">
    <x-page-header :title="__('New user')" :back="route('admin.users.index')" />
    <form method="POST" action="{{ route('admin.users.store') }}" class="card card-body max-w-2xl">
        @include('admin.users._form')
    </form>
</x-layouts.app>
