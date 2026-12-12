<x-layouts.app :title="__('Site settings')">
    <x-page-header :title="__('Site settings')" />

    <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="card card-body max-w-2xl space-y-4">
        @csrf
        @method('PUT')

        <x-field name="site_name" :label="__('Site name')" :value="$siteName" required maxlength="60" />
        <x-field name="current_semester" :label="__('Current semester')" :value="$currentSemester" :hint="__('Shown on the dashboard, e.g. Gasal 2026/2027.')" required />

        <div>
            <label for="logo" class="label">{{ __('Logo') }}</label>
            <div class="flex items-center gap-4">
                @if ($siteLogo)
                    <img src="{{ asset('storage/'.$siteLogo) }}" alt="" class="h-12 w-12 rounded-md object-cover">
                @endif
                <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="block w-full text-[14px] text-ios-secondary file:mr-3 file:rounded-ios-sm file:border-0 file:bg-ios-fill file:px-3 file:py-1.5 file:text-[13px] file:font-medium file:text-ios-blue">
            </div>
            <p class="hint">{{ __('Square image, PNG, JPG or WebP, up to 1 MB.') }}</p>
            @error('logo') <p class="error-text">{{ $message }}</p> @enderror
            @if ($siteLogo)
                <label class="mt-2 flex items-center gap-2 text-[14px]"><input type="checkbox" name="remove_logo" value="1" class="checkbox"> {{ __('Remove logo') }}</label>
            @endif
        </div>

        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        </div>
    </form>
</x-layouts.app>
