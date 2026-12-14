{{-- The signed-in student's submission, grade (FR-16) and the hand-in form (FR-15). Needs $course, $assignment, $submission. --}}
@use('App\Support\Score')
<h2 class="section-title mt-6">{{ __('Your submission') }}</h2>

@if ($submission?->isGraded())
    <div class="card card-body mb-3">
        <div class="flex items-baseline justify-between gap-3">
            <p class="text-[15px] font-semibold">{{ __('Your grade') }}</p>
            <p class="text-[22px] font-bold tabular-nums">{{ Score::outOf($submission->score, $assignment->max_score) }}</p>
        </div>
        @if (filled($submission->feedback))
            <p class="mt-2 text-[15px] whitespace-pre-line text-ios-secondary">{{ $submission->feedback }}</p>
        @endif
        <p class="hint mt-2">{{ __('Graded by :name on :date.', ['name' => $submission->grader?->name ?? '–', 'date' => local_time($submission->graded_at)]) }}</p>
    </div>
@endif

@if ($submission)
    <div class="card overflow-hidden">
        <div class="list-row justify-between">
            <span class="text-[14px] text-ios-secondary">{{ __('Status') }}</span>
            <span class="flex gap-1">
                @if ($submission->isGraded())
                    <span class="badge badge-indigo">{{ __('Graded') }}</span>
                @endif
                @if ($submission->is_late)
                    <span class="badge badge-orange">{{ __('Late') }}</span>
                @else
                    <span class="badge badge-green">{{ __('Submitted') }}</span>
                @endif
            </span>
        </div>
        <div class="list-row justify-between">
            <span class="text-[14px] text-ios-secondary">{{ __('Submitted at') }}</span>
            <span class="text-[14px]">{{ local_time($submission->submitted_at) }}</span>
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
@endif

@if (! $assignment->hasOpened())
    <div class="card card-body text-[14px] text-ios-secondary">
        {{ __('You can hand in your work from :date.', ['date' => local_time($assignment->open_at)]) }}
    </div>
@elseif ($submission && ! $submission->isGraded() && $assignment->isPastDue())
    <p class="mt-3 text-[13px] text-ios-secondary">{{ __('The due date has passed, so your submission can no longer be changed.') }}</p>
@elseif (! $submission || $submission->canBeReplaced())
    @php $accept = collect($assignment->uploadExtensions())->map(fn ($t) => '.'.$t)->join(','); @endphp
    <form method="POST" action="{{ route('courses.assignments.submit', [$course, $assignment]) }}" enctype="multipart/form-data"
          @class(['card card-body', 'mt-3' => $submission])>
        @csrf
        <h3 class="mb-3 text-[15px] font-semibold">{{ $submission ? __('Replace your submission') : __('Hand in your work') }}</h3>

        @if ($assignment->isPastDue())
            <p class="mb-3 rounded-ios-sm bg-ios-orange/15 px-3 py-2 text-[13px] text-[#c93400]">
                {{ __('The due date has passed. You can still hand in once; it is marked late and cannot be changed afterwards.') }}
            </p>
        @endif

        <div>
            <label for="file" class="label">{{ __('File') }}</label>
            <input id="file" type="file" name="file" accept="{{ $accept }}"
                   class="block w-full text-[14px] text-ios-secondary file:mr-3 file:rounded-ios-sm file:border-0 file:bg-ios-fill file:px-3 file:py-1.5 file:text-[13px] file:font-medium file:text-ios-blue">
            <p class="hint">
                {{ __('Allowed: :types. Up to :size MB.', [
                    'types' => collect($assignment->allowedExtensions())->map(fn ($t) => '.'.$t)->join(', '),
                    'size' => intdiv(config('moodie.assignments.max_file_kb'), 1024),
                ]) }}
                @if ($submission?->hasFile()) {{ __('Leave empty to keep your current file.') }} @endif
            </p>
            @error('file') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="mt-4">
            <label for="text" class="label">{{ __('Online text (optional)') }}</label>
            <textarea id="text" name="text" rows="5" maxlength="20000"
                      @class(['input', 'input-error' => $errors->has('text')])>{{ old('text', $submission?->text) }}</textarea>
            @error('text') <p class="error-text">{{ $message }}</p> @enderror
        </div>

        <div class="mt-4 flex justify-end">
            <button type="submit" class="btn btn-primary">
                <x-icon name="upload" class="h-4 w-4" /> {{ $submission ? __('Submit again') : __('Submit') }}
            </button>
        </div>
    </form>
@endif
