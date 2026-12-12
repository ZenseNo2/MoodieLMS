<x-layouts.guest :title="__('Reset password')">
    <form method="POST" action="{{ route('password.update') }}" class="card card-body space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <h2 class="text-[20px] font-semibold">{{ __('Reset password') }}</h2>

        <x-field name="email" type="email" :label="__('Email')" :value="$email" autocomplete="email" required />
        <x-field name="password" type="password" :label="__('New password')" autocomplete="new-password" :hint="__('At least 8 characters.')" required />
        <x-field name="password_confirmation" type="password" :label="__('Confirm new password')" autocomplete="new-password" required />

        <button type="submit" class="btn btn-primary w-full py-2.5">{{ __('Save new password') }}</button>
    </form>
</x-layouts.guest>
