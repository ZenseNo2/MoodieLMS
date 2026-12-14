{{--
    Assignments and quizzes inside one course section (Member C, FR-14 to FR-24).
    Included under each section row on the course home: @include('courses._activities', ['section' => $section])
--}}
@foreach ($section->assignments as $assignment)
    <a href="{{ route('courses.assignments.show', [$course, $assignment]) }}" class="list-row list-row-link pl-6 sm:pl-12">
        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-ios-sm bg-ios-blue/10 text-ios-blue">
            <x-icon name="file" class="h-4 w-4" />
        </span>
        <div class="min-w-0 flex-1">
            <p class="truncate text-[15px]">{{ $assignment->title }}</p>
            <p class="text-[13px] text-ios-secondary">{{ __('Assignment') }} · {{ $assignment->timingLabel() }}</p>
        </div>
        @if ($assignment->submitted)
            <span class="badge badge-green"><x-icon name="check" class="h-3 w-3" /> {{ __('Submitted') }}</span>
        @endif
        <x-icon name="chevron-right" class="h-4 w-4 shrink-0 text-ios-tertiary" />
    </a>
@endforeach

@foreach ($section->quizzes as $quiz)
    <a href="{{ route('courses.quizzes.show', [$course, $quiz]) }}" class="list-row list-row-link pl-6 sm:pl-12">
        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-ios-sm bg-ios-orange/15 text-ios-orange">
            <x-icon name="list" class="h-4 w-4" />
        </span>
        <div class="min-w-0 flex-1">
            <p class="truncate text-[15px]">{{ $quiz->title }}</p>
            <p class="text-[13px] text-ios-secondary">{{ __('Quiz') }} · {{ $quiz->timingLabel() }}</p>
        </div>
        @if ($quiz->submitted)
            <span class="badge badge-green"><x-icon name="check" class="h-3 w-3" /> {{ __('Done') }}</span>
        @endif
        <x-icon name="chevron-right" class="h-4 w-4 shrink-0 text-ios-tertiary" />
    </a>
@endforeach

@if ($canManage)
    <div class="list-row gap-1 py-1.5 pl-6 sm:pl-12">
        <a href="{{ route('courses.assignments.create', [$course, 'section' => $section->id]) }}" class="btn btn-plain btn-sm">
            <x-icon name="plus" class="h-4 w-4" /> {{ __('Add assignment') }}
        </a>
        <a href="{{ route('courses.quizzes.create', [$course, 'section' => $section->id]) }}" class="btn btn-plain btn-sm">
            <x-icon name="plus" class="h-4 w-4" /> {{ __('Add quiz') }}
        </a>
    </div>
@endif
