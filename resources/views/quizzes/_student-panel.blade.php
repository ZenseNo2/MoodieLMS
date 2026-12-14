{{-- The signed-in student's attempts and the start / continue button (FR-17). --}}
@use('App\Support\Score')
@php
    $inProgress = $myAttempts->first(fn ($a) => ! $a->isFinished());
    $finished = $myAttempts->filter->isFinished();
    $best = $finished->max(fn ($a) => (float) $a->score);
@endphp
<h2 class="section-title">{{ __('Your attempts') }}</h2>
<div class="card card-body mb-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-[14px] text-ios-secondary">
                {{ __('Attempts used: :used of :max', ['used' => $myAttempts->count(), 'max' => $quiz->max_attempts]) }}
            </p>
            @if ($finished->isNotEmpty())
                <p class="text-[15px] font-semibold tabular-nums">{{ __('Best score') }}: {{ Score::outOf($best, $totalPoints) }}</p>
            @endif
        </div>

        @if ($inProgress)
            <a href="{{ route('courses.quizzes.attempts.show', [$course, $quiz, $inProgress]) }}" class="btn btn-primary">
                <x-icon name="pencil" class="h-4 w-4" /> {{ __('Continue attempt') }}
            </a>
        @elseif ($startBlockedBy === null)
            <form method="POST" action="{{ route('courses.quizzes.attempts.store', [$course, $quiz]) }}"
                  data-confirm="{{ $quiz->time_limit_min ? trans_choice('Start now? You will have :count minute.|Start now? You will have :count minutes.', $quiz->time_limit_min) : __('Start the quiz now?') }}">
                @csrf
                <button class="btn btn-primary">
                    <x-icon name="clock" class="h-4 w-4" /> {{ $myAttempts->isEmpty() ? __('Start quiz') : __('Start another attempt') }}
                </button>
            </form>
        @else
            <p class="text-[14px] font-medium text-ios-secondary">{{ $startBlockedBy }}</p>
        @endif
    </div>
</div>

@if ($myAttempts->isNotEmpty())
    <div class="card mb-6 overflow-hidden">
        @foreach ($myAttempts as $attempt)
            <a href="{{ route('courses.quizzes.attempts.show', [$course, $quiz, $attempt]) }}" class="list-row list-row-link">
                <span class="badge badge-gray tabular-nums">{{ $loop->iteration }}</span>
                <div class="min-w-0 flex-1">
                    <p class="text-[15px]">
                        {{ $attempt->isFinished() ? __('Handed in :date', ['date' => local_time($attempt->finished_at)]) : __('In progress') }}
                    </p>
                    @if ($attempt->needsGrading())
                        <p class="text-[12px] text-ios-secondary">{{ __('Waiting for grading') }}</p>
                    @endif
                </div>
                @if ($attempt->isFinished())
                    <span class="text-[15px] font-medium tabular-nums">{{ Score::outOf($attempt->score, $totalPoints) }}</span>
                @endif
                <x-icon name="chevron-right" class="h-4 w-4 shrink-0 text-ios-tertiary" />
            </a>
        @endforeach
    </div>
@endif
