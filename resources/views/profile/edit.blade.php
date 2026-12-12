<x-layouts.app :title="__('Profile')">
    <x-page-header :title="__('Profile')" :subtitle="$user->nrp_nip.' · '.$user->roleLabel()" />

    <div class="grid gap-6 lg:grid-cols-2">
        <section>
            <h2 class="section-title">{{ __('Your details') }}</h2>
            <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="card card-body space-y-4">
                @csrf
                @method('PUT')

                <div class="flex items-center gap-4">
                    <x-avatar :user="$user" size="h-16 w-16" text="text-[20px]" />
                    <div class="flex-1">
                        <label for="avatar" class="label">{{ __('Photo') }}</label>
                        <input id="avatar" type="file" name="avatar" accept="image/png,image/jpeg,image/webp" class="block w-full text-[14px] text-ios-secondary file:mr-3 file:rounded-ios-sm file:border-0 file:bg-ios-fill file:px-3 file:py-1.5 file:text-[13px] file:font-medium file:text-ios-blue">
                        <p class="hint">{{ __('JPG, PNG or WebP, up to 2 MB.') }}</p>
                        @error('avatar') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                </div>

                <x-field name="name" :label="__('Full name')" :value="$user->name" required />
                <x-field name="email" type="email" :label="__('Email')" :value="$user->email" :hint="__('Used for password reset links and email notifications.')" />

                <div>
                    <label for="locale" class="label">{{ __('Language') }}</label>
                    <select id="locale" name="locale" class="input">
                        @foreach (config('moodie.locales') as $code => $label)
                            <option value="{{ $code }}" @selected(old('locale', $user->locale) === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center justify-between gap-2">
                    @if ($user->avatar_path)
                        <button form="remove-avatar" type="submit" class="btn btn-plain text-ios-red">{{ __('Remove photo') }}</button>
                    @else
                        <span></span>
                    @endif
                    <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
                </div>
            </form>
            <form id="remove-avatar" method="POST" action="{{ route('profile.avatar.destroy') }}">@csrf @method('DELETE')</form>
        </section>

        <section>
            <h2 class="section-title">{{ __('Change password') }}</h2>
            <form method="POST" action="{{ route('profile.password') }}" class="card card-body space-y-4">
                @csrf
                @method('PUT')
                <x-field name="current_password" type="password" bag="password" :label="__('Current password')" autocomplete="current-password" required />
                <x-field name="password" type="password" bag="password" :label="__('New password')" :hint="__('At least 8 characters.')" autocomplete="new-password" required />
                <x-field name="password_confirmation" type="password" bag="password" :label="__('Confirm new password')" autocomplete="new-password" required />
                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary">{{ __('Change password') }}</button>
                </div>
            </form>
        </section>
    </div>
</x-layouts.app>
