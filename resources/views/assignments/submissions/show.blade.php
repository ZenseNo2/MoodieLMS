{{-- One student's submission with the grading form (FR-16). --}}
@use('App\Support\Score')
<x-layouts.app :title="$submission->student->name.' · '.$assignment->title">
    <x-page-header :title="$submission->student->name"
                   :subtitle="$submission->student->nrp_nip.' · '.$assignment->title"
                   :back="route('courses.assignments.submissions.index', [$course, $assignment])" />

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
            <h2 class="section-title">{{ __('Submission') }}</h2>
            <div class="card overflow-hidden">
                <div class="list-row justify-between">
                    <span class="text-[14px] text-ios-secondary">{{ __('Submitted at') }}</span>
                    <span class="flex items-center gap-2 text-[14px]">
                        {{ local_time($submission->submitted_at) }}
                        @if ($submission->is_late)
                            <span class="badge badge-orange">{{ __('Late') }}</span>
                        @endif
                    </span>
                </div>
                @if ($submission->hasFile())
                    <a href="{{ route('courses.assignments.submissions.file', [$course, $assignment, $submission]) }}" class="list-row list-row-link">
                        <x-icon name="paperclip" class="h-4 w-4 shrink-0 text-ios-secondary" />
                        <span class="min-w-0 flex-1 truncate text-[15px] text-ios-blue">{{ $submission->original_name }}</span>
                        <x-icon name="download" class="h-4 w-4 shrink-0 text-ios-tertiary" />
                    </a>
                @endif
                @if (filled($submission->text))
                    <div class="list-row">
                        <p class="text-[15px] whitespace-pre-line">{{ $submission->text }}</p>
                    </div>
                @endif
            </div>
        </section>

        <section>
            <h2 class="section-title">{{ __('Grade') }}</h2>
            <form method="POST" action="{{ route('courses.assignments.submissions.grade', [$course, $assignment, $submission]) }}" class="card card-body">
                @csrf
                @method('PUT')

                <x-field name="score" type="number" step="0.01" min="0" :max="$assignment->max_score"
                         :label="__('Score (out of :max)', ['max' => $assignment->max_score])"
                         :value="$submission->score !== null ? Score::format($submission->score) : null" required autofocus />

                <div class="mt-4">
                    <label for="feedback" class="label">{{ __('Feedback') }}</label>
                    <textarea id="feedback" name="feedback" rows="6" maxlength="5000"
                              @class(['input', 'input-error' => $errors->has('feedback')])>{{ old('feedback', $submission->feedback) }}</textarea>
                    @error('feedback') <p class="error-text">{{ $message }}</p> @enderror
                </div>

                @if ($submission->isGraded())
                    <p class="hint mt-3">
                        {{ __('Graded by :name on :date.', ['name' => $submission->grader?->name ?? '–', 'date' => local_time($submission->graded_at)]) }}
                    </p>
                @endif

                <button type="submit" class="btn btn-primary mt-4 w-full">{{ __('Save grade') }}</button>
                <p class="hint text-center">{{ __('The student is notified when the grade changes.') }}</p>
            </form>
        </section>
    </div>
</x-layouts.app>
