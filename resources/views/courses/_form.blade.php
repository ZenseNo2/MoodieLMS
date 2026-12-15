{{-- Course form, shared by create and edit (FR-07, FR-09). --}}
@csrf
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="code" :label="__('Course code')" :value="$course->code" required maxlength="20" placeholder="IF4101"
             :hint="__('Letters, numbers, dots and dashes. Students type it to join.')" />
    <x-field name="semester" :label="__('Semester')" :value="$course->semester" required maxlength="30" placeholder="Gasal 2026/2027" />
    <x-field name="name" :label="__('Course name')" :value="$course->name" required maxlength="255" class="sm:col-span-2" />

    <div class="sm:col-span-2">
        <label for="description" class="label">{{ __('Description') }}</label>
        <textarea id="description" name="description" rows="4" maxlength="5000"
                  @class(['input', 'input-error' => $errors->has('description')])>{{ old('description', $course->description) }}</textarea>
        @error('description') <p class="error-text">{{ $message }}</p> @enderror
    </div>

    <x-field name="enrollment_key" :label="__('Enrollment key')" :value="$course->enrollment_key" maxlength="50" autocomplete="off"
             :hint="__('Leave empty to stop students joining by themselves.')" />

    <div>
        <label for="cover" class="label">{{ __('Cover image') }}</label>
        <input id="cover" name="cover" type="file" accept="image/jpeg,image/png,image/webp" @class(['input', 'input-error' => $errors->has('cover')])>
        <p class="hint">{{ __('JPG, PNG or WebP, max 2 MB.') }}</p>
        @error('cover') <p class="error-text">{{ $message }}</p> @enderror
        @if ($course->coverUrl())
            <label class="mt-2 inline-flex items-center gap-1.5 text-[14px]">
                <input type="checkbox" name="remove_cover" value="1" class="checkbox"> {{ __('Remove current cover') }}
            </label>
        @endif
    </div>

    <fieldset class="space-y-2 sm:col-span-2">
        <legend class="label">{{ __('Visibility') }}</legend>
        <label class="flex items-start gap-2 text-[14px]">
            <input type="hidden" name="is_visible" value="0">
            <input type="checkbox" name="is_visible" value="1" class="checkbox mt-0.5" @checked(old('is_visible', $course->is_visible ?? true))>
            <span>{{ __('Visible to students') }}<span class="hint block">{{ __('Hidden courses are only shown to their lecturers and admins.') }}</span></span>
        </label>
        @if ($course->exists)
            <label class="flex items-start gap-2 text-[14px]">
                <input type="checkbox" name="archived" value="1" class="checkbox mt-0.5" @checked(old('archived', (bool) $course->archived_at))>
                <span>{{ __('Archived') }}<span class="hint block">{{ __('For the end of the semester: the course leaves the dashboard and nobody can join it.') }}</span></span>
            </label>
        @endif
    </fieldset>
</div>

<div class="mt-5 flex justify-end gap-2">
    <a href="{{ $course->exists ? route('courses.show', $course) : route('courses.index') }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
    <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
</div>
