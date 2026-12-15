<x-layouts.app :title="__('Edit material')">
    <x-page-header :title="__('Edit material')" :subtitle="$course->code.' · '.$material->title" :back="route('courses.materials.show', [$course, $material])" />

    <form method="POST" action="{{ route('courses.materials.update', [$course, $material]) }}" enctype="multipart/form-data" class="card card-body max-w-2xl">
        @method('PUT')
        @include('materials._form')
    </form>
</x-layouts.app>
