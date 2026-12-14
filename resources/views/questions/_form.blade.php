{{--
    Question form, shared by create and edit (FR-21).
    The answer fields for each type sit in <fieldset data-question-type="…">; a small script shows the one that fits.
--}}
@use('App\Models\Question')
@use('App\Support\Score')
@php
    $currentType = old('type', $question->type);
    $options = old('options', $question->exists && $question->type === Question::TYPE_MC ? $question->options->pluck('text')->all() : []);
    $options = array_pad($options, Question::MAX_OPTIONS, '');
    $correct = old('correct', $question->exists && $question->type === Question::TYPE_MC
        ? $question->options->search(fn ($o) => $o->is_correct)
        : null);
    $tfAnswer = old('tf_answer', $question->exists && $question->type === Question::TYPE_TF
        ? ($question->options->firstWhere('is_correct', true)?->text === Question::TRUE_TEXT ? 'true' : 'false')
        : null);
@endphp
@csrf
<div class="grid gap-4 sm:grid-cols-3">
    <div class="sm:col-span-2">
        <label for="type" class="label">{{ __('Question type') }}</label>
        <select id="type" name="type" class="input" data-question-type-select>
            @foreach (Question::typeLabels() as $value => $label)
                <option value="{{ $value }}" @selected($currentType === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('type') <p class="error-text">{{ $message }}</p> @enderror
    </div>

    <x-field name="points" type="number" step="0.01" min="0.01" max="100" :label="__('Points')"
             :value="$question->points !== null ? Score::format($question->points) : null" required />

    <div class="sm:col-span-3">
        <label for="text" class="label">{{ __('Question') }}</label>
        <textarea id="text" name="text" rows="4" maxlength="5000" required
                  @class(['input', 'input-error' => $errors->has('text')])>{{ old('text', $question->text) }}</textarea>
        @error('text') <p class="error-text">{{ $message }}</p> @enderror
    </div>

    {{-- Multiple choice: up to six options, one marked right --}}
    <fieldset class="sm:col-span-3" data-question-type="{{ Question::TYPE_MC }}">
        <legend class="label">{{ __('Answer options') }}</legend>
        <p class="hint mb-2 mt-0">{{ __('Fill in two to six options and tick the right one. Empty rows are ignored.') }}</p>
        <div class="space-y-2">
            @foreach ($options as $i => $text)
                <div class="flex items-center gap-2">
                    <input type="radio" name="correct" value="{{ $i }}" class="checkbox shrink-0" aria-label="{{ __('Right answer') }}"
                           @checked((string) $correct === (string) $i)>
                    <span class="w-5 shrink-0 text-[13px] font-medium text-ios-secondary">{{ chr(65 + $i) }}.</span>
                    <input type="text" name="options[{{ $i }}]" value="{{ $text }}" maxlength="1000" class="input"
                           placeholder="{{ __('Option :letter', ['letter' => chr(65 + $i)]) }}">
                </div>
            @endforeach
        </div>
        @error('options') <p class="error-text">{{ $message }}</p> @enderror
        @error('options.*') <p class="error-text">{{ $message }}</p> @enderror
        @error('correct') <p class="error-text">{{ $message }}</p> @enderror
    </fieldset>

    {{-- True / false --}}
    <fieldset class="sm:col-span-3" data-question-type="{{ Question::TYPE_TF }}">
        <legend class="label">{{ __('Right answer') }}</legend>
        <div class="flex gap-4">
            @foreach (['true' => __('True'), 'false' => __('False')] as $value => $label)
                <label class="inline-flex items-center gap-1.5 text-[15px]">
                    <input type="radio" name="tf_answer" value="{{ $value }}" class="checkbox" @checked($tfAnswer === $value)> {{ $label }}
                </label>
            @endforeach
        </div>
        @error('tf_answer') <p class="error-text">{{ $message }}</p> @enderror
    </fieldset>

    {{-- Short answer and essay --}}
    @foreach ([Question::TYPE_SHORT, Question::TYPE_ESSAY] as $manualType)
        <div class="sm:col-span-3 rounded-ios-sm bg-ios-fill-soft px-3 py-2 text-[13px] text-ios-secondary" data-question-type="{{ $manualType }}">
            {{ $manualType === Question::TYPE_SHORT
                ? __('Students type a short answer. You grade it after the quiz.')
                : __('Students write a longer answer. You grade it after the quiz.') }}
        </div>
    @endforeach
</div>

<div class="mt-5 flex flex-wrap justify-end gap-2">
    <a href="{{ route('courses.questions.index', $course) }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
    @unless ($question->exists)
        <button type="submit" name="add_another" value="1" class="btn btn-secondary">{{ __('Save and add another') }}</button>
    @endunless
    <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
</div>

<script>
    // Show only the answer fields for the chosen question type (without JS every field shows and still works).
    (() => {
        const select = document.querySelector('[data-question-type-select]');
        const sync = () => document.querySelectorAll('[data-question-type]').forEach((el) => {
            el.hidden = el.dataset.questionType !== select.value;
            el.querySelectorAll('input').forEach((input) => (input.disabled = el.hidden));
        });
        select.addEventListener('change', sync);
        sync();
    })();
</script>
