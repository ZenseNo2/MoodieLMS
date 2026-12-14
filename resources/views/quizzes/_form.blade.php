{{-- Quiz settings, shared by create and edit (FR-17). Times are typed in Asia/Jakarta. --}}
@use('App\Models\Quiz')
@use('App\Support\FormTime')
@csrf
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="title" :label="__('Title')" :value="$quiz->title" required maxlength="255" class="sm:col-span-2" />

    <div class="sm:col-span-2">
        <label for="section_id" class="label">{{ __('Section') }}</label>
        <select id="section_id" name="section_id" @class(['input', 'input-error' => $errors->has('section_id')]) required>
            @foreach ($sections as $section)
                <option value="{{ $section->id }}" @selected((int) old('section_id', $quiz->section_id) === $section->id)>{{ $section->title }}</option>
            @endforeach
        </select>
        @error('section_id') <p class="error-text">{{ $message }}</p> @enderror
    </div>

    <x-field name="open_at" type="datetime-local" :label="__('Opens')" :value="FormTime::forInput($quiz->open_at)"
             :hint="__('Leave empty to open now. Times are in WIB (Asia/Jakarta).')" />

    <x-field name="close_at" type="datetime-local" :label="__('Closes')" :value="FormTime::forInput($quiz->close_at)"
             :hint="__('Leave empty to keep it open. Attempts still running are submitted at this time.')" />

    <x-field name="time_limit_min" type="number" :label="__('Time limit (minutes)')" :value="$quiz->time_limit_min"
             min="1" :max="Quiz::MAX_TIME_LIMIT_MIN" :hint="__('Leave empty for no time limit.')" />

    <x-field name="max_attempts" type="number" :label="__('Attempts allowed')" :value="$quiz->max_attempts"
             min="1" :max="Quiz::MAX_ATTEMPTS" required :hint="__('The best attempt counts.')" />

    <div class="sm:col-span-2">
        <label for="description" class="label">{{ __('Description (optional)') }}</label>
        <textarea id="description" name="description" rows="4" maxlength="5000"
                  @class(['input', 'input-error' => $errors->has('description')])>{{ old('description', $quiz->description) }}</textarea>
        @error('description') <p class="error-text">{{ $message }}</p> @enderror
    </div>

    <label class="flex items-center gap-2 text-[14px] sm:col-span-2">
        <input type="hidden" name="shuffle" value="0">
        <input type="checkbox" name="shuffle" value="1" class="checkbox" @checked(old('shuffle', $quiz->shuffle))>
        {{ __('Shuffle the questions and answer options for each attempt') }}
    </label>
</div>

<div class="mt-5 flex justify-end gap-2">
    <a href="{{ $quiz->exists ? route('courses.quizzes.show', [$course, $quiz]) : route('courses.show', $course) }}"
       class="btn btn-secondary">{{ __('Cancel') }}</a>
    <button type="submit" class="btn btn-primary">{{ $quiz->exists ? __('Save') : __('Save and add questions') }}</button>
</div>
