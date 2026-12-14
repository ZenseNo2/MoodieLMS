<x-layouts.app :title="__('New quiz')">
    <x-page-header :title="__('New quiz')" :subtitle="$course->code.' · '.$course->name" :back="route('courses.show', $course)" />

    @if ($sections->isEmpty())
        <div class="card max-w-2xl">
            <x-empty icon="list" :title="__('No sections yet')" :text="__('Add a section to the course first, then put the quiz in it.')" />
        </div>
    @else
        <form method="POST" action="{{ route('courses.quizzes.store', $course) }}" class="card card-body max-w-2xl">
            @include('quizzes._form')
        </form>
    @endif
</x-layouts.app>
