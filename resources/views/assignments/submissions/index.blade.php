{{-- Every student's submission for one assignment, for grading, and a ZIP of all of them (FR-16). --}}
@use('App\Support\Score')
<x-layouts.app :title="__('Submissions').' · '.$assignment->title">
    <x-page-header :title="__('Submissions')" :subtitle="$assignment->title.' · '.$course->code"
                   :back="route('courses.assignments.show', [$course, $assignment])">
        @if ($submittedCount > 0)
            <x-slot:actions>
                <a href="{{ route('courses.assignments.submissions.download', [$course, $assignment]) }}" class="btn btn-secondary">
                    <x-icon name="download" class="h-4 w-4" /> {{ __('Download all (ZIP)') }}
                </a>
            </x-slot:actions>
        @endif
    </x-page-header>

    @php
        $tabs = ['all' => __('All'), 'ungraded' => __('To grade'), 'missing' => __('Not submitted')];
    @endphp
    <div class="segmented mb-4" role="tablist">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('courses.assignments.submissions.index', [$course, $assignment, 'filter' => $key]) }}"
               @class(['is-active' => $filter === $key]) role="tab" aria-selected="{{ $filter === $key ? 'true' : 'false' }}">
                {{ $label }} <span class="tabular-nums text-ios-tertiary">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('Student') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="hidden md:table-cell">{{ __('Submitted at') }}</th>
                    <th class="text-right">{{ __('Score') }}</th>
                    <th class="text-right"><span class="sr-only">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php $submission = $row->submission; @endphp
                    <tr>
                        <td>
                            <div class="flex items-center gap-2.5">
                                <x-avatar :user="$row->student" size="h-8 w-8" text="text-[12px]" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ $row->student->name }}</p>
                                    <p class="text-[12px] text-ios-secondary tabular-nums">{{ $row->student->nrp_nip }}</p>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="flex flex-wrap gap-1">
                                @if (! $submission)
                                    <span class="badge badge-gray">{{ __('Not submitted') }}</span>
                                @else
                                    @if ($submission->isGraded())
                                        <span class="badge badge-indigo">{{ __('Graded') }}</span>
                                    @else
                                        <span class="badge badge-blue">{{ __('To grade') }}</span>
                                    @endif
                                    @if ($submission->is_late)
                                        <span class="badge badge-orange">{{ __('Late') }}</span>
                                    @endif
                                @endif
                            </div>
                        </td>
                        <td class="hidden text-ios-secondary md:table-cell">{{ $submission ? local_time($submission->submitted_at) : '–' }}</td>
                        <td class="text-right tabular-nums">{{ $submission?->isGraded() ? Score::outOf($submission->score, $assignment->max_score) : '–' }}</td>
                        <td class="text-right">
                            @if ($submission)
                                <a href="{{ route('courses.assignments.submissions.show', [$course, $assignment, $submission]) }}"
                                   class="btn {{ $submission->isGraded() ? 'btn-secondary' : 'btn-primary' }} btn-sm">
                                    {{ $submission->isGraded() ? __('View') : __('Grade') }}
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <x-empty icon="users" :title="$filter === 'all' ? __('No students in this course yet') : __('Nobody here')" />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $rows->links() }}
</x-layouts.app>
