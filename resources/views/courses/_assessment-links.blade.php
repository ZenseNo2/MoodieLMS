{{-- Buttons in the course header for Member C's tools (FR-17 to FR-24). Needs $course and $canManage. --}}
@if ($canManage)
    <a href="{{ route('courses.questions.index', $course) }}" class="btn btn-secondary">
        <x-icon name="list" class="h-4 w-4" /> {{ __('Question bank') }}
    </a>
@endif
