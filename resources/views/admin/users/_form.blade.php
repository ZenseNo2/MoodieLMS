@csrf
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="name" :label="__('Full name')" :value="$user->name" required class="sm:col-span-2" />
    <x-field name="nrp_nip" :label="__('NRP / NIP')" :value="$user->nrp_nip" :hint="__('NRP for students, NIP for lecturers and staff. Used to log in.')" required />
    <x-field name="email" type="email" :label="__('Email (optional)')" :value="$user->email" />

    <div>
        <label for="role" class="label">{{ __('Role') }}</label>
        <select id="role" name="role" class="input" @disabled($user->exists && $user->is(auth()->user()))>
            @foreach (\App\Models\User::ROLES as $r)
                <option value="{{ $r }}" @selected(old('role', $user->role) === $r)>{{ __(ucfirst($r)) }}</option>
            @endforeach
        </select>
        @if ($user->exists && $user->is(auth()->user()))
            <input type="hidden" name="role" value="admin">
            <p class="hint">{{ __('You cannot change your own role.') }}</p>
        @endif
        @error('role') <p class="error-text">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="locale" class="label">{{ __('Language') }}</label>
        <select id="locale" name="locale" class="input">
            @foreach (config('moodie.locales') as $code => $label)
                <option value="{{ $code }}" @selected(old('locale', $user->locale ?? 'id') === $code)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <x-field name="password" type="password" :label="$user->exists ? __('New password (leave empty to keep)') : __('Password')"
             :hint="__('At least 8 characters.')" autocomplete="new-password" :required="! $user->exists" />
    <x-field name="password_confirmation" type="password" :label="__('Confirm password')" autocomplete="new-password" :required="! $user->exists" />

    <label class="flex items-center gap-2 text-[14px] sm:col-span-2">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" class="checkbox" @checked(old('is_active', $user->is_active ?? true)) @disabled($user->exists && $user->is(auth()->user()))>
        {{ __('Account is active') }}
    </label>
</div>

<div class="mt-5 flex justify-end gap-2">
    <a href="{{ route('admin.users.index') }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
    <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
</div>
