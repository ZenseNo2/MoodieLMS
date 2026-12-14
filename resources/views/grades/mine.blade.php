{{-- A student's own grades and feedback in one course (FR-24). --}}
@use('App\Services\GradebookService')
@use('App\Support\Score')
<x-layouts.app :title="__('My grades').' · '.$course->code">
    <x-page-header :title="__('My grades')" :subtitle="$course->code.' · '.$course->name" :back="route('courses.show', $course)" />

    @if ($items->isEmpty())
        <div class="card"><x-empty icon="list" :title="__('No assignments or quizzes yet')" :text="__('Grades appear here once the course has assignments or quizzes.')" /></div>
    @else
        @php $percent = GradebookService::percent($grades['total'], $maxTotal); @endphp
        <div class="card card-body mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-[13px] text-ios-secondary">{{ __('Total') }}</p>
                <p class="text-[28px] font-bold tabular-nums">{{ Score::outOf($grades['total'], $maxTotal) }}</p>
            </div>
            @if ($percent !== null)
                <p class="text-[22px] font-semibold tabular-nums text-ios-secondary">{{ Score::format($percent) }}%</p>
            @endif
            <p class="w-full text-[12px] text-ios-tertiary">{{ __('Quizzes count the best attempt. Items without a grade count as 0 in the total.') }}</p>
        </div>

        <div class="card overflow-hidden">
            @foreach ($items as $item)
                @php
                    $cell = $grades['cells'][$item->key];
                    $url = $item->type === 'assignment' ? route('courses.assignments.show', [$course, $item->model]) : route('courses.quizzes.show', [$course, $item->model]);
                @endphp
                <a href="{{ $url }}" class="list-row list-row-link items-start">
                    <span @class([
                        'mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-ios-sm',
                        'bg-ios-blue/10 text-ios-blue' => $item->type === 'assignment',
                        'bg-ios-orange/15 text-ios-orange' => $item->type === 'quiz',
                    ])>
                        <x-icon :name="$item->type === 'assignment' ? 'file' : 'list'" class="h-4 w-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-[15px] font-medium">{{ $item->title }}</p>
                        <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[13px] text-ios-secondary">
                            {{ $item->type === 'assignment' ? __('Assignment') : __('Quiz') }}
                            @switch($cell->status)
                                @case(GradebookService::STATUS_MISSING)
                                    <span class="badge badge-gray">{{ $item->type === 'assignment' ? __('Not submitted') : __('Not taken') }}</span>
                                    @break
                                @case(GradebookService::STATUS_SUBMITTED)
                                    <span class="badge badge-blue">{{ __('Waiting for grading') }}</span>
                                    @break
                                @case(GradebookService::STATUS_PENDING)
                                    <span class="badge badge-orange">{{ __('Written answers still to grade') }}</span>
                                    @break
                                @default
                                    <span class="badge badge-green">{{ __('Graded') }}</span>
                            @endswitch
                            @if ($cell->late)
                                <span class="badge badge-orange">{{ __('Late') }}</span>
                            @endif
                        </div>
                        @if (filled($cell->feedback))
                            <p class="mt-2 rounded-ios-sm bg-ios-fill-soft px-3 py-2 text-[14px] whitespace-pre-line text-ios-label">{{ $cell->feedback }}</p>
                        @endif
                    </div>
                    <span class="shrink-0 text-[15px] font-semibold tabular-nums">
                        {{ $cell->score !== null ? Score::outOf($cell->score, $item->max) : '– / '.Score::format($item->max) }}
                    </span>
                </a>
            @endforeach
        </div>
    @endif
</x-layouts.app>
