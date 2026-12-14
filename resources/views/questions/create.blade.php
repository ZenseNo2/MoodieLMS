<x-layouts.app :title="__('New question')">
    <x-page-header :title="__('New question')" :subtitle="$course->code.' · '.__('Question bank')" :back="route('courses.questions.index', $course)" />

    <form method="POST" action="{{ route('courses.questions.store', $course) }}" class="card card-body max-w-2xl">
        @include('questions._form')
    </form>
</x-layouts.app>
