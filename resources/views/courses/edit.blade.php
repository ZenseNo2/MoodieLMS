<x-layouts.app :title="__('Edit course')">
    <x-page-header :title="__('Edit course')" :subtitle="$course->code.' · '.$course->name" :back="route('courses.show', $course)" />

    <form method="POST" action="{{ route('courses.update', $course) }}" enctype="multipart/form-data" class="card card-body max-w-2xl">
        @method('PUT')
        @include('courses._form')
    </form>
</x-layouts.app>
