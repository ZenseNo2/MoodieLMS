<x-layouts.app :title="__('Edit assignment')">
    <x-page-header :title="__('Edit assignment')" :subtitle="$assignment->title" :back="route('courses.assignments.show', [$course, $assignment])" />

    <form method="POST" action="{{ route('courses.assignments.update', [$course, $assignment]) }}" class="card card-body max-w-2xl">
        @method('PUT')
        @include('assignments._form')
    </form>
</x-layouts.app>
