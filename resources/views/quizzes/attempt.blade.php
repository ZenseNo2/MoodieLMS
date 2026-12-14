{{--
    Taking a quiz (FR-17, FR-18). Answers autosave a moment after each change; when the timer reaches zero
    the form hands itself in. The server checks the deadline again, so the timer is only a convenience.
    With $preview (lecturers) the same page shows the quiz without saving anything.
--}}
@use('App\Models\Question')
@use('App\Support\Score')
@php $preview ??= false; @endphp
<x-layouts.app :title="$quiz->title">
    <x-page-header :title="$quiz->title" :subtitle="$course->code.' · '.trans_choice(':count question|:count questions', $questions->count())"
                   :back="$preview ? route('courses.quizzes.show', [$course, $quiz]) : null" />

    <form id="quiz-form" method="POST" @if ($preview) onsubmit="return false" @else action="{{ route('courses.quizzes.attempts.save', [$course, $quiz, $attempt]) }}" @endif
          data-seconds-left="{{ $preview ? '' : ($secondsLeft ?? '') }}">
        @csrf

        {{-- Timer and save status stay in view while scrolling --}}
        <div class="sticky top-14 z-20 -mx-4 mb-4 flex items-center justify-between gap-3 border-b border-ios-separator/70 bg-ios-bg/90 px-4 py-2 backdrop-blur">
            <p id="quiz-save-status" @class(['text-[13px]', 'font-medium text-ios-orange' => $preview, 'text-ios-secondary' => ! $preview]) aria-live="polite">
                {{ $preview ? __('Preview: this is what students see. Nothing you choose is saved.') : __('Answers are saved automatically.') }}
            </p>
            @if ($secondsLeft !== null)
                <p class="flex items-center gap-1.5 text-[15px] font-semibold tabular-nums" role="timer">
                    <x-icon name="clock" class="h-4 w-4" />
                    <span class="sr-only">{{ __('Time left') }}</span>
                    <span id="quiz-timer">{{ gmdate($secondsLeft >= 3600 ? 'G:i:s' : 'i:s', $secondsLeft) }}</span>
                </p>
            @endif
        </div>

        <div class="mx-auto max-w-3xl space-y-4">
            @foreach ($questions as $question)
                @php $answer = $answers->get($question->id); $field = 'answers['.$question->id.']'; @endphp
                <fieldset class="card card-body">
                    <legend class="sr-only">{{ __('Question :number', ['number' => $loop->iteration]) }}</legend>
                    <p class="mb-1 text-[12px] font-medium text-ios-secondary">
                        {{ __('Question :number', ['number' => $loop->iteration]) }} ·
                        {{ trans_choice(':count point|:count points', (float) $question->points, ['count' => Score::format($question->points)]) }}
                    </p>
                    <p class="mb-3 text-[16px] leading-relaxed whitespace-pre-line">{{ $question->text }}</p>

                    @if ($question->hasOptions())
                        <div class="space-y-2">
                            @foreach ($question->options as $option)
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-ios-sm border border-ios-separator/70 px-3 py-2.5 text-[15px] transition hover:bg-ios-fill-soft has-[:checked]:border-ios-blue has-[:checked]:bg-ios-blue/5">
                                    <input type="radio" name="{{ $field }}" value="{{ $option->id }}" class="checkbox mt-0.5 shrink-0"
                                           @checked($answer?->option_id === $option->id)>
                                    <span>{{ Question::optionLabel($option) }}</span>
                                </label>
                            @endforeach
                        </div>
                    @elseif ($question->type === Question::TYPE_SHORT)
                        <input type="text" name="{{ $field }}" value="{{ $answer?->answer_text }}" maxlength="1000" class="input"
                               placeholder="{{ __('Your answer') }}" autocomplete="off">
                    @else
                        <textarea name="{{ $field }}" rows="8" maxlength="20000" class="input"
                                  placeholder="{{ __('Your answer') }}">{{ $answer?->answer_text }}</textarea>
                    @endif
                </fieldset>
            @endforeach

            <div class="flex flex-wrap items-center justify-end gap-2 pb-4">
                @if ($preview)
                    <a href="{{ route('courses.quizzes.show', [$course, $quiz]) }}" class="btn btn-secondary">{{ __('Close preview') }}</a>
                @else
                    <button type="submit" name="action" value="save" class="btn btn-secondary">{{ __('Save') }}</button>
                    <button type="submit" name="action" value="finish" class="btn btn-primary"
                            onclick="return confirm(@js(__('Hand in your answers? You cannot change them afterwards.')))">
                        <x-icon name="send" class="h-4 w-4" /> {{ __('Hand in') }}
                    </button>
                @endif
            </div>
        </div>
    </form>

    @unless ($preview)
    <x-slot:scripts>
        <script>
            (() => {
                const form = document.getElementById('quiz-form');
                const status = document.getElementById('quiz-save-status');
                const timer = document.getElementById('quiz-timer');
                const text = @js(['saved' => __('Saved at :time'), 'saving' => __('Saving…'), 'failed' => __('Could not save. Check your connection.'), 'timeUp' => __('Time is up. Handing in…')]);
                let handingIn = false;

                // Hand the form in as it is (used when time runs out).
                const handIn = () => {
                    if (handingIn) return;
                    handingIn = true;
                    status.textContent = text.timeUp;
                    const action = document.createElement('input');
                    Object.assign(action, { type: 'hidden', name: 'action', value: 'finish' });
                    form.append(action);
                    form.submit();
                };

                // Autosave two seconds after the last change.
                let pending;
                const save = async () => {
                    if (handingIn) return;
                    status.textContent = text.saving;
                    try {
                        // getAttribute: the buttons are named "action", so form.action would be a button, not the URL.
                        const data = await window.moodie.fetchJson(form.getAttribute('action'), { method: 'POST', body: new FormData(form) });
                        if (data.finished) { window.location = data.redirect; return; }
                        status.textContent = text.saved.replace(':time', data.saved_at);
                    } catch {
                        status.textContent = text.failed;
                    }
                };
                const queueSave = () => { clearTimeout(pending); pending = setTimeout(save, 2000); };
                form.addEventListener('change', queueSave);
                form.addEventListener('input', queueSave);

                // Countdown from the seconds the server gave us, so a wrong clock on the phone does not matter.
                const secondsLeft = parseInt(form.dataset.secondsLeft, 10);
                if (timer && !Number.isNaN(secondsLeft)) {
                    const endsAt = Date.now() + secondsLeft * 1000;
                    const pad = (n) => String(n).padStart(2, '0');
                    const tick = () => {
                        const left = Math.max(0, Math.round((endsAt - Date.now()) / 1000));
                        const h = Math.floor(left / 3600), m = Math.floor((left % 3600) / 60), s = left % 60;
                        timer.textContent = (h ? h + ':' + pad(m) : pad(m)) + ':' + pad(s);
                        timer.parentElement.classList.toggle('text-ios-red', left <= 60);
                        if (left === 0) handIn(); else setTimeout(tick, 500);
                    };
                    tick();
                }
            })();
        </script>
    </x-slot:scripts>
    @endunless
</x-layouts.app>
