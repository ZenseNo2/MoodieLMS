{{-- The course question bank (FR-21). --}}
@use('App\Models\Question')
@use('App\Support\Score')
<x-layouts.app :title="__('Question bank').' · '.$course->code">
    <x-page-header :title="__('Question bank')" :subtitle="$course->code.' · '.$course->name" :back="route('courses.show', $course)">
        <x-slot:actions>
            <a href="{{ route('courses.questions.create', $course) }}" class="btn btn-primary">
                <x-icon name="plus" class="h-4 w-4" /> {{ __('New question') }}
            </a>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <div class="relative min-w-56 flex-1">
            <x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-ios-tertiary" />
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search questions') }}" class="input pl-9">
        </div>
        <select name="type" class="input w-auto" onchange="this.form.submit()">
            <option value="">{{ __('All types') }}</option>
            @foreach (Question::typeLabels() as $value => $label)
                <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary">{{ __('Search') }}</button>
    </form>

    <div class="card overflow-hidden">
        @forelse ($questions as $question)
            @php $locked = $question->answers_count > 0; @endphp
            <div class="list-row items-start">
                <div class="min-w-0 flex-1">
                    <div class="mb-1 flex flex-wrap items-center gap-1.5">
                        <span @class([
                            'badge',
                            'badge-blue' => $question->type === Question::TYPE_MC,
                            'badge-indigo' => $question->type === Question::TYPE_TF,
                            'badge-orange' => $question->type === Question::TYPE_SHORT,
                            'badge-gray' => $question->type === Question::TYPE_ESSAY,
                        ])>{{ $question->typeLabel() }}</span>
                        <span class="text-[12px] text-ios-secondary tabular-nums">{{ trans_choice(':count point|:count points', (float) $question->points, ['count' => Score::format($question->points)]) }}</span>
                        @if ($question->quizzes_count > 0)
                            <span class="text-[12px] text-ios-secondary">· {{ trans_choice('In :count quiz|In :count quizzes', $question->quizzes_count) }}</span>
                        @endif
                        @if ($locked)
                            <span class="inline-flex items-center gap-0.5 text-[12px] text-ios-tertiary" title="{{ __('Students have answered this question, so it can no longer be changed. Duplicate it instead.') }}">
                                · <x-icon name="lock" class="h-3 w-3" /> {{ __('Answered') }}
                            </span>
                        @endif
                    </div>
                    <p class="line-clamp-3 text-[15px] whitespace-pre-line">{{ $question->text }}</p>
                    @if ($question->hasOptions())
                        <ul class="mt-1.5 space-y-0.5 text-[13px]">
                            @foreach ($question->options as $option)
                                <li @class(['flex items-center gap-1', 'font-medium text-[#248a3d]' => $option->is_correct, 'text-ios-secondary' => ! $option->is_correct])>
                                    <x-icon :name="$option->is_correct ? 'check' : 'x'" class="h-3 w-3 shrink-0" />
                                    {{ Question::optionLabel($option) }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="flex shrink-0 items-center gap-1">
                    @unless ($locked)
                        <a href="{{ route('courses.questions.edit', [$course, $question]) }}" class="btn btn-plain btn-sm" title="{{ __('Edit') }}">
                            <x-icon name="pencil" class="h-4 w-4" /><span class="sr-only">{{ __('Edit') }}</span>
                        </a>
                    @endunless
                    <form method="POST" action="{{ route('courses.questions.duplicate', [$course, $question]) }}">
                        @csrf
                        <button class="btn btn-plain btn-sm" title="{{ __('Duplicate') }}">
                            <x-icon name="copy" class="h-4 w-4" /><span class="sr-only">{{ __('Duplicate') }}</span>
                        </button>
                    </form>
                    @unless ($locked)
                        <form method="POST" action="{{ route('courses.questions.destroy', [$course, $question]) }}"
                              data-confirm="{{ __('Delete this question? It is also removed from every quiz.') }}">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-plain btn-sm text-ios-red hover:bg-ios-red/10" title="{{ __('Delete') }}">
                                <x-icon name="trash" class="h-4 w-4" /><span class="sr-only">{{ __('Delete') }}</span>
                            </button>
                        </form>
                    @endunless
                </div>
            </div>
        @empty
            <x-empty icon="list" :title="$total === 0 ? __('The question bank is empty') : __('No questions match')"
                     :text="$total === 0 ? __('Add questions here, then use them in quizzes.') : null" />
        @endforelse
    </div>

    {{ $questions->links() }}
</x-layouts.app>
