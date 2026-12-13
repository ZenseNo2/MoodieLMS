{{-- Assignment form, shared by create and edit (FR-14). Times are typed in Asia/Jakarta. --}}
@use('App\Support\FormTime')
@csrf
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="title" :label="__('Title')" :value="$assignment->title" required maxlength="255" class="sm:col-span-2" />

    <div>
        <label for="section_id" class="label">{{ __('Section') }}</label>
        <select id="section_id" name="section_id" @class(['input', 'input-error' => $errors->has('section_id')]) required>
            @foreach ($sections as $section)
                <option value="{{ $section->id }}" @selected((int) old('section_id', $assignment->section_id) === $section->id)>{{ $section->title }}</option>
            @endforeach
        </select>
        @error('section_id') <p class="error-text">{{ $message }}</p> @enderror
    </div>

    <x-field name="max_score" type="number" :label="__('Maximum score')" :value="$assignment->max_score"
             min="1" :max="config('moodie.assignments.max_score')" required />

    <x-field name="open_at" type="datetime-local" :label="__('Opens')" :value="FormTime::forInput($assignment->open_at)"
             :hint="__('Leave empty to open now. Times are in WIB (Asia/Jakarta).')" />

    <x-field name="due_at" type="datetime-local" :label="__('Due')" :value="FormTime::forInput($assignment->due_at)"
             :hint="__('Leave empty for no due date. Work sent after this is marked late.')" />

    <div class="sm:col-span-2">
        <label for="instructions" class="label">{{ __('Instructions') }}</label>
        <textarea id="instructions" name="instructions" rows="8" maxlength="20000"
                  @class(['input', 'input-error' => $errors->has('instructions')])>{{ old('instructions', $assignment->instructions) }}</textarea>
        @error('instructions') <p class="error-text">{{ $message }}</p> @enderror
    </div>

    <fieldset class="sm:col-span-2">
        <legend class="label">{{ __('Allowed file types') }}</legend>
        @php $chosen = old('allowed_types', $assignment->allowed_types ? explode(',', $assignment->allowed_types) : []); @endphp
        <div class="flex flex-wrap gap-x-4 gap-y-2">
            @foreach ($fileTypes as $type)
                <label class="inline-flex items-center gap-1.5 text-[14px]">
                    <input type="checkbox" name="allowed_types[]" value="{{ $type }}" class="checkbox" @checked(in_array($type, $chosen, true))>
                    .{{ $type }}
                </label>
            @endforeach
        </div>
        <p class="hint">{{ __('Leave all unticked to accept any of these types.') }}</p>
        @error('allowed_types') <p class="error-text">{{ $message }}</p> @enderror
        @error('allowed_types.*') <p class="error-text">{{ $message }}</p> @enderror
    </fieldset>
</div>

<div class="mt-5 flex justify-end gap-2">
    <a href="{{ $assignment->exists ? route('courses.assignments.show', [$course, $assignment]) : route('courses.show', $course) }}"
       class="btn btn-secondary">{{ __('Cancel') }}</a>
    <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
</div>
