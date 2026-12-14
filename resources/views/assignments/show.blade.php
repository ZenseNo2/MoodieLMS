{{-- One assignment (FR-14) with the student's own submission (FR-15). --}}
<x-layouts.app :title="$assignment->title">
    <x-page-header :title="$assignment->title" :back="route('courses.show', $course)"
                   :subtitle="$course->code.' · '.$assignment->section->title">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('courses.assignments.submissions.index', [$course, $assignment]) }}" class="btn btn-primary">
                    <x-icon name="check" class="h-4 w-4" /> {{ __('Submissions') }}
                    <span class="tabular-nums opacity-80">{{ $submittedCount }}</span>
                </a>
                <a href="{{ route('courses.assignments.edit', [$course, $assignment]) }}" class="btn btn-secondary">
                    <x-icon name="pencil" class="h-4 w-4" /> {{ __('Edit') }}
                </a>
                <form method="POST" action="{{ route('courses.assignments.destroy', [$course, $assignment]) }}"
                      data-confirm="{{ __('Delete :title? Its submissions are deleted too.', ['title' => $assignment->title]) }}">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-danger"><x-icon name="trash" class="h-4 w-4" /> {{ __('Delete') }}</button>
                </form>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
            <h2 class="section-title">{{ __('Instructions') }}</h2>
            <div class="card card-body">
                @if (filled($assignment->instructions))
                    <p class="text-[15px] leading-relaxed whitespace-pre-line">{{ $assignment->instructions }}</p>
                @else
                    <p class="text-[15px] text-ios-secondary">{{ __('No instructions.') }}</p>
                @endif
            </div>

            @if ($canSubmit)
                @include('assignments._submission')
            @endif
        </section>

        <section>
            <h2 class="section-title">{{ __('Details') }}</h2>
            <div class="card overflow-hidden">
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Status') }}</span>
                    @if (! $assignment->hasOpened())
                        <span class="badge badge-gray">{{ __('Not open yet') }}</span>
                    @elseif ($assignment->isPastDue())
                        <span class="badge badge-red">{{ __('Past due') }}</span>
                    @else
                        <span class="badge badge-green">{{ __('Open') }}</span>
                    @endif
                </div>
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Opens') }}</span>
                    <span class="text-[14px]">{{ $assignment->open_at ? local_time($assignment->open_at) : __('Now') }}</span>
                </div>
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Due') }}</span>
                    <span class="text-[14px] font-medium">{{ $assignment->due_at ? local_time($assignment->due_at) : __('No due date') }}</span>
                </div>
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Maximum score') }}</span>
                    <span class="text-[14px] tabular-nums">{{ $assignment->max_score }}</span>
                </div>
                <div class="list-row justify-between gap-6">
                    <span class="shrink-0 text-[14px] text-ios-secondary">{{ __('File types') }}</span>
                    <span class="text-right text-[14px]">{{ collect($assignment->allowedExtensions())->map(fn ($t) => '.'.$t)->join(', ') }}</span>
                </div>
                @if ($canManage)
                    <a href="{{ route('courses.assignments.submissions.index', [$course, $assignment]) }}" class="list-row list-row-link justify-between">
                        <span class="text-[14px] text-ios-secondary">{{ __('Submitted') }}</span>
                        <span class="flex items-center gap-1 text-[14px] tabular-nums text-ios-blue">
                            {{ __(':done of :total students', ['done' => $submittedCount, 'total' => $studentCount]) }}
                            <x-icon name="chevron-right" class="h-4 w-4" />
                        </span>
                    </a>
                    @if ($ungradedCount > 0)
                        <a href="{{ route('courses.assignments.submissions.index', [$course, $assignment, 'filter' => 'ungraded']) }}" class="list-row list-row-link justify-between">
                            <span class="text-[14px] text-ios-secondary">{{ __('To grade') }}</span>
                            <span class="count-pill">{{ $ungradedCount }}</span>
                        </a>
                    @endif
                @endif
            </div>
        </section>
    </div>
</x-layouts.app>
