<x-layouts.app :title="__('Edit quiz')">
    <x-page-header :title="__('Edit quiz')" :subtitle="$quiz->title" :back="route('courses.quizzes.show', [$course, $quiz])" />

    <form method="POST" action="{{ route('courses.quizzes.update', [$course, $quiz]) }}" class="card card-body max-w-2xl">
        @method('PUT')
        @include('quizzes._form')
    </form>
</x-layouts.app>
