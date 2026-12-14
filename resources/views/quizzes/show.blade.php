{{-- One quiz (FR-17): details for everyone, the student's attempts, the question list for lecturers. --}}
@use('App\Models\Question')
@use('App\Support\Score')
<x-layouts.app :title="$quiz->title">
    <x-page-header :title="$quiz->title" :back="route('courses.show', $course)" :subtitle="$course->code.' · '.$quiz->section->title">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('courses.quizzes.attempts.index', [$course, $quiz]) }}" class="btn btn-primary">
                    <x-icon name="check" class="h-4 w-4" /> {{ __('Attempts') }}
                    @if ($toGradeCount > 0)<span class="count-pill" title="{{ __('To grade') }}">{{ $toGradeCount }}</span>@endif
                </a>
                <a href="{{ route('courses.quizzes.questions.index', [$course, $quiz]) }}" class="btn btn-secondary">
                    <x-icon name="list" class="h-4 w-4" /> {{ __('Questions') }} <span class="tabular-nums opacity-80">{{ $questionCount }}</span>
                </a>
                @if ($questionCount > 0)
                    <a href="{{ route('courses.quizzes.attempts.preview', [$course, $quiz]) }}" class="btn btn-secondary">
                        <x-icon name="search" class="h-4 w-4" /> {{ __('Preview') }}
                    </a>
                @endif
                <a href="{{ route('courses.quizzes.edit', [$course, $quiz]) }}" class="btn btn-secondary">
                    <x-icon name="pencil" class="h-4 w-4" /> {{ __('Edit') }}
                </a>
                <form method="POST" action="{{ route('courses.quizzes.destroy', [$course, $quiz]) }}"
                      data-confirm="{{ __('Delete :title? All attempts and answers are deleted too.', ['title' => $quiz->title]) }}">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-danger"><x-icon name="trash" class="h-4 w-4" /> {{ __('Delete') }}</button>
                </form>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
            @if ($canAttempt)
                @include('quizzes._student-panel')
            @endif

            @if (filled($quiz->description))
                <h2 class="section-title">{{ __('Description') }}</h2>
                <div class="card card-body mb-6">
                    <p class="text-[15px] leading-relaxed whitespace-pre-line">{{ $quiz->description }}</p>
                </div>
            @endif

            @if ($canManage)
                <h2 class="section-title">{{ __('Questions') }}</h2>
                <div class="card overflow-hidden">
                    @forelse ($questions as $question)
                        <div class="list-row items-start">
                            <span class="badge badge-gray mt-0.5 tabular-nums">{{ $loop->iteration }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="text-[15px] whitespace-pre-line">{{ $question->text }}</p>
                                <p class="mt-0.5 text-[12px] text-ios-secondary">
                                    {{ $question->typeLabel() }} · {{ trans_choice(':count point|:count points', (float) $question->points, ['count' => Score::format($question->points)]) }}
                                    @if ($question->hasOptions())
                                        · {{ __('Answer') }}: {{ $question->options->where('is_correct', true)->map(fn ($o) => Question::optionLabel($o))->join(', ') }}
                                    @endif
                                </p>
                            </div>
                        </div>
                    @empty
                        <x-empty icon="list" :title="__('No questions yet')" :text="__('Add questions from the question bank before students start.')">
                            <a href="{{ route('courses.quizzes.questions.index', [$course, $quiz]) }}" class="btn btn-primary mt-3">
                                <x-icon name="plus" class="h-4 w-4" /> {{ __('Add questions') }}
                            </a>
                        </x-empty>
                    @endforelse
                </div>
            @endif
        </section>

        <section>
            <h2 class="section-title">{{ __('Details') }}</h2>
            <div class="card overflow-hidden">
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Status') }}</span>
                    @if (! $quiz->hasOpened())
                        <span class="badge badge-gray">{{ __('Not open yet') }}</span>
                    @elseif ($quiz->isClosed())
                        <span class="badge badge-red">{{ __('Closed') }}</span>
                    @else
                        <span class="badge badge-green">{{ __('Open') }}</span>
                    @endif
                </div>
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Opens') }}</span>
                    <span class="text-[14px]">{{ $quiz->open_at ? local_time($quiz->open_at) : __('Now') }}</span>
                </div>
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Closes') }}</span>
                    <span class="text-[14px] font-medium">{{ $quiz->close_at ? local_time($quiz->close_at) : __('Never') }}</span>
                </div>
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Time limit') }}</span>
                    <span class="text-[14px]">{{ $quiz->time_limit_min ? trans_choice(':count minute|:count minutes', $quiz->time_limit_min) : __('None') }}</span>
                </div>
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Attempts allowed') }}</span>
                    <span class="text-[14px] tabular-nums">{{ $quiz->max_attempts }}</span>
                </div>
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Questions') }}</span>
                    <span class="text-[14px] tabular-nums">{{ $questionCount }}</span>
                </div>
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Total points') }}</span>
                    <span class="text-[14px] tabular-nums">{{ Score::format($totalPoints) }}</span>
                </div>
            </div>
        </section>
    </div>
</x-layouts.app>
