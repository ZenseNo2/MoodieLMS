{{-- Buttons in the course header for Member C's tools (FR-21 to FR-24). Needs $course and $canManage. --}}
@if ($canManage)
    <a href="{{ route('courses.grades.index', $course) }}" class="btn btn-secondary">
        <x-icon name="check" class="h-4 w-4" /> {{ __('Gradebook') }}
    </a>
    <a href="{{ route('courses.questions.index', $course) }}" class="btn btn-secondary">
        <x-icon name="list" class="h-4 w-4" /> {{ __('Question bank') }}
    </a>
@else
    <a href="{{ route('courses.grades.index', $course) }}" class="btn btn-secondary">
        <x-icon name="check" class="h-4 w-4" /> {{ __('My grades') }}
    </a>
@endif
