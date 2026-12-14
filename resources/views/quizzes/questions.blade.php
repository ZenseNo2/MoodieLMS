{{-- Pick and order a quiz's questions from the course question bank (FR-17, FR-20). --}}
@use('App\Models\Question')
@use('App\Support\Score')
<x-layouts.app :title="__('Questions').' · '.$quiz->title">
    <x-page-header :title="__('Quiz questions')" :subtitle="$quiz->title.' · '.$course->code"
                   :back="route('courses.quizzes.show', [$course, $quiz])">
        <x-slot:actions>
            <a href="{{ route('courses.questions.create', $course) }}" class="btn btn-secondary">
                <x-icon name="plus" class="h-4 w-4" /> {{ __('New question in the bank') }}
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($locked)
        <p class="mb-4 flex items-start gap-2 rounded-ios bg-ios-fill px-4 py-3 text-[14px] text-ios-secondary">
            <x-icon name="lock" class="mt-0.5 h-4 w-4 shrink-0" />
            {{ __('Students have started this quiz, so its questions can no longer change.') }}
        </p>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- In this quiz, in order --}}
        <section>
            <h2 class="section-title">
                {{ __('In this quiz') }} · {{ $chosen->count() }} · {{ trans_choice(':count point|:count points', (float) $chosen->sum('points'), ['count' => Score::format($chosen->sum('points'))]) }}
            </h2>
            <div class="card overflow-hidden">
                @forelse ($chosen as $question)
                    <div class="list-row items-start">
                        <span class="badge badge-gray mt-0.5 tabular-nums">{{ $loop->iteration }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="line-clamp-3 text-[15px] whitespace-pre-line">{{ $question->text }}</p>
                            <p class="mt-0.5 text-[12px] text-ios-secondary">
                                {{ $question->typeLabel() }} · {{ trans_choice(':count point|:count points', (float) $question->points, ['count' => Score::format($question->points)]) }}
                            </p>
                        </div>
                        @unless ($locked)
                            <div class="flex shrink-0 items-center">
                                @foreach (['up' => 'chevron-left', 'down' => 'chevron-right'] as $direction => $icon)
                                    <form method="POST" action="{{ route('courses.quizzes.questions.move', [$course, $quiz, $question]) }}">
                                        @csrf
                                        <input type="hidden" name="direction" value="{{ $direction }}">
                                        <button class="btn btn-plain btn-sm" title="{{ $direction === 'up' ? __('Move up') : __('Move down') }}"
                                                @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))>
                                            <x-icon :name="$icon" class="h-4 w-4 rotate-90" />
                                            <span class="sr-only">{{ $direction === 'up' ? __('Move up') : __('Move down') }}</span>
                                        </button>
                                    </form>
                                @endforeach
                                <form method="POST" action="{{ route('courses.quizzes.questions.destroy', [$course, $quiz, $question]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-plain btn-sm text-ios-red hover:bg-ios-red/10" title="{{ __('Remove from quiz') }}">
                                        <x-icon name="x" class="h-4 w-4" /><span class="sr-only">{{ __('Remove from quiz') }}</span>
                                    </button>
                                </form>
                            </div>
                        @endunless
                    </div>
                @empty
                    <x-empty icon="list" :title="__('No questions yet')" :text="__('Tick questions from the bank to add them.')" />
                @endforelse
            </div>
        </section>

        {{-- From the bank --}}
        @unless ($locked)
            <section>
                <div class="mb-2 flex items-end justify-between gap-2">
                    <h2 class="section-title mb-0">{{ __('From the question bank') }}</h2>
                    <form method="GET">
                        <select name="type" class="input w-auto py-1 text-[13px]" onchange="this.form.submit()" aria-label="{{ __('Question type') }}">
                            <option value="">{{ __('All types') }}</option>
                            @foreach (Question::typeLabels() as $value => $label)
                                <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>

                <form method="POST" action="{{ route('courses.quizzes.questions.store', [$course, $quiz]) }}">
                    @csrf
                    <div class="card overflow-hidden">
                        @forelse ($available as $question)
                            <label class="list-row list-row-link cursor-pointer items-start">
                                <input type="checkbox" name="question_ids[]" value="{{ $question->id }}" class="checkbox mt-1 shrink-0">
                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-3 text-[15px] whitespace-pre-line">{{ $question->text }}</p>
                                    <p class="mt-0.5 text-[12px] text-ios-secondary">
                                        {{ $question->typeLabel() }} · {{ trans_choice(':count point|:count points', (float) $question->points, ['count' => Score::format($question->points)]) }}
                                    </p>
                                </div>
                            </label>
                        @empty
                            <x-empty icon="list" :title="__('Nothing left to add')" :text="__('Every question in the bank is already in this quiz, or the bank is empty.')" />
                        @endforelse
                    </div>
                    @error('question_ids') <p class="error-text">{{ $message }}</p> @enderror
                    @error('question_ids.*') <p class="error-text">{{ $message }}</p> @enderror
                    @if ($available->isNotEmpty())
                        <div class="mt-3 flex justify-end">
                            <button type="submit" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> {{ __('Add ticked questions') }}</button>
                        </div>
                    @endif
                </form>
            </section>
        @endunless
    </div>
</x-layouts.app>
