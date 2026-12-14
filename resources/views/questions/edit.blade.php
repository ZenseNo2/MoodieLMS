<x-layouts.app :title="__('Edit question')">
    <x-page-header :title="__('Edit question')" :subtitle="$course->code.' · '.__('Question bank')" :back="route('courses.questions.index', $course)" />

    <form method="POST" action="{{ route('courses.questions.update', [$course, $question]) }}" class="card card-body max-w-2xl">
        @method('PUT')
        @include('questions._form')
    </form>
</x-layouts.app>
