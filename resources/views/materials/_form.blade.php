{{-- Material form, shared by create and edit (FR-12, FR-13). The type is chosen on create and fixed after. --}}
@csrf
<input type="hidden" name="type" value="{{ $material->type }}">
<div class="grid gap-4">
    <x-field name="title" :label="__('Title')" :value="$material->title" required maxlength="255" />

    <div>
        <label for="section_id" class="label">{{ __('Section') }}</label>
        <select id="section_id" name="section_id" @class(['input', 'input-error' => $errors->has('section_id')]) required>
            @foreach ($sections as $section)
                <option value="{{ $section->id }}" @selected((int) old('section_id', $material->section_id) === $section->id)>{{ $section->title }}</option>
            @endforeach
        </select>
        @error('section_id') <p class="error-text">{{ $message }}</p> @enderror
    </div>

    @if ($material->type === 'file')
        <div>
            <label for="file" class="label">{{ __('File') }}</label>
            <input id="file" name="file" type="file" accept=".pdf,.ppt,.pptx,.doc,.docx,.zip" @class(['input', 'input-error' => $errors->has('file')]) @required(! $material->file_path)>
            <p class="hint">
                {{ __('PDF, PPT, PPTX, DOC, DOCX or ZIP, max 20 MB.') }}
                @if ($material->file_path) {{ __('Current file: :name. Choose a new file to replace it.', ['name' => $material->original_name]) }} @endif
            </p>
            @error('file') <p class="error-text">{{ $message }}</p> @enderror
        </div>
    @elseif ($material->type === 'link')
        <x-field name="url" type="url" :label="__('Link')" :value="$material->url" required maxlength="2048" placeholder="https://"
                 :hint="__('YouTube links play right on the material page.')" />
    @else
        <div>
            <label for="body" class="label">{{ __('Content') }}</label>
            <textarea id="body" name="body" rows="14" maxlength="50000" required
                      @class(['input font-mono text-[14px]', 'input-error' => $errors->has('body')])>{{ old('body', $material->body) }}</textarea>
            <p class="hint">{{ __('Markdown: **bold**, *italic*, # Heading, - list, [link](https://…), ![image](https://…/image.png). HTML is removed.') }}</p>
            @error('body') <p class="error-text">{{ $message }}</p> @enderror
        </div>
    @endif
</div>

<div class="mt-5 flex justify-end gap-2">
    <a href="{{ $material->exists ? route('courses.materials.show', [$course, $material]) : route('courses.show', $course) }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
    <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
</div>
