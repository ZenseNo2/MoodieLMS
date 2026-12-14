{{--
    The result of one attempt (FR-18). Students see their own; lecturers see anyone's.
    Students see which answers were right, but the right option is only shown once the quiz has closed.
    With $canGrade, lecturers give points to short answers and essays here (FR-19).
--}}
@use('App\Models\Question')
@use('App\Support\Score')
<x-layouts.app :title="__('Result').' · '.$quiz->title">
    <x-page-header :title="$quiz->title" :back="route('courses.quizzes.show', [$course, $quiz])"
                   :subtitle="($isOwner ? '' : $attempt->student->name.' · ').__('Started :date', ['date' => local_time($attempt->started_at)])" />

    <div class="mx-auto max-w-3xl space-y-4">
        <div class="card card-body flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-[13px] text-ios-secondary">{{ __('Score') }}</p>
                <p class="text-[28px] font-bold tabular-nums">{{ Score::outOf($attempt->score ?? 0, $totalPoints) }}</p>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @if (! $attempt->isFinished())
                    <span class="badge badge-blue">{{ __('In progress') }}</span>
                @elseif ($attempt->needsGrading())
                    <span class="badge badge-orange">{{ __('Waiting for grading') }}</span>
                @else
                    <span class="badge badge-green">{{ __('Graded') }}</span>
                @endif
                @if ($attempt->isFinished())
                    <span class="badge badge-gray">{{ __('Handed in :date', ['date' => local_time($attempt->finished_at)]) }}</span>
                @endif
            </div>
            @if ($attempt->needsGrading())
                <p class="w-full text-[13px] text-ios-secondary">{{ __('Written answers are graded by the lecturer. The score goes up when they are graded.') }}</p>
            @endif
            @if (! $showRightAnswers)
                <p class="w-full text-[13px] text-ios-secondary">{{ __('The right answers appear here after the quiz closes.') }}</p>
            @endif
        </div>

        @if ($canGrade)
            <form method="POST" action="{{ route('courses.quizzes.attempts.grade', [$course, $quiz, $attempt]) }}" class="space-y-4">
                @csrf
                @method('PUT')
        @endif

        @foreach ($questions as $question)
            @php
                $answer = $answers->get($question->id);
                $awarded = $answer?->points_awarded;
            @endphp
            <section class="card card-body">
                <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-[12px] font-medium text-ios-secondary">{{ __('Question :number', ['number' => $loop->iteration]) }}</p>
                    @if ($awarded === null && $attempt->isFinished())
                        <span class="badge badge-orange">{{ __('Waiting for grading') }}</span>
                    @elseif ($awarded !== null)
                        <span @class(['badge tabular-nums', 'badge-green' => (float) $awarded >= (float) $question->points, 'badge-red' => (float) $awarded == 0, 'badge-orange' => (float) $awarded > 0 && (float) $awarded < (float) $question->points])>
                            {{ Score::outOf($awarded, $question->points) }}
                        </span>
                    @endif
                </div>
                <p class="mb-3 text-[16px] leading-relaxed whitespace-pre-line">{{ $question->text }}</p>

                @if ($question->hasOptions())
                    <ul class="space-y-1.5">
                        @foreach ($question->options as $option)
                            @php
                                $chosen = $answer?->option_id === $option->id;
                                $markRight = $showRightAnswers && $option->is_correct;
                                $tone = match (true) {
                                    $markRight => 'border-ios-green bg-ios-green/10',                      // the right option (once revealed)
                                    $chosen && ! $option->is_correct && $attempt->isFinished() => 'border-ios-red bg-ios-red/5',
                                    $chosen => 'border-ios-blue bg-ios-blue/5',                            // chosen, right but not revealed yet
                                    default => 'border-ios-separator/70',
                                };
                            @endphp
                            <li class="flex items-start gap-2 rounded-ios-sm border px-3 py-2 text-[15px] {{ $tone }}">
                                <x-icon :name="$chosen ? 'check' : 'x'" @class(['mt-0.5 h-4 w-4 shrink-0', 'invisible' => ! $chosen]) />
                                <span class="flex-1">{{ Question::optionLabel($option) }}</span>
                                @if ($chosen)
                                    <span class="text-[12px] text-ios-secondary">{{ $isOwner ? __('Your answer') : __('Their answer') }}</span>
                                @endif
                                @if ($markRight)
                                    <span class="text-[12px] font-medium text-[#248a3d]">{{ __('Right answer') }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if (! $answer?->option_id)
                        <p class="mt-2 text-[13px] text-ios-secondary">{{ __('Not answered') }}</p>
                    @endif
                @else
                    @if (filled($answer?->answer_text))
                        <p class="rounded-ios-sm bg-ios-fill-soft px-3 py-2 text-[15px] whitespace-pre-line">{{ $answer->answer_text }}</p>
                    @else
                        <p class="text-[13px] text-ios-secondary">{{ __('Not answered') }}</p>
                    @endif

                    @if ($canGrade)
                        @php $field = 'points.'.$question->id; @endphp
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <label for="points-{{ $question->id }}" class="text-[14px] font-medium">{{ __('Points') }}</label>
                            <input id="points-{{ $question->id }}" type="number" name="points[{{ $question->id }}]" step="0.01" min="0"
                                   max="{{ $question->points }}" value="{{ old($field, $awarded !== null ? Score::format($awarded) : '') }}"
                                   @class(['input w-28 tabular-nums', 'input-error' => $errors->has($field)])>
                            <span class="text-[14px] text-ios-secondary">/ {{ Score::format($question->points) }}</span>
                            @error($field) <p class="error-text w-full">{{ $message }}</p> @enderror
                        </div>
                    @endif
                @endif
            </section>
        @endforeach

        @if ($canGrade)
                <div class="flex justify-end pb-4">
                    <button type="submit" class="btn btn-primary"><x-icon name="check" class="h-4 w-4" /> {{ __('Save points') }}</button>
                </div>
            </form>
        @endif
    </div>
</x-layouts.app>
