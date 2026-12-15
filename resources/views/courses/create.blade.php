<x-layouts.app :title="__('Create course')">
    <x-page-header :title="__('Create course')" :back="route('courses.index')" />

    <form method="POST" action="{{ route('courses.store') }}" enctype="multipart/form-data" class="card card-body max-w-2xl">
        @include('courses._form')
    </form>
</x-layouts.app>
