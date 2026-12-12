<x-layouts.guest :title="__('Log in')">
    <form method="POST" action="{{ route('login') }}" class="card card-body space-y-4">
        @csrf
        <div>
            <h2 class="text-[20px] font-semibold">{{ __('Log in') }}</h2>
            <p class="text-[14px] text-ios-secondary">{{ __('Use your NRP (students) or NIP (lecturers and staff).') }}</p>
        </div>

        <x-field name="nrp_nip" :label="__('NRP / NIP')" autocomplete="username" inputmode="numeric" required autofocus />
        <x-field name="password" type="password" :label="__('Password')" autocomplete="current-password" required />

        <div class="flex items-center justify-between text-[14px]">
            <label class="flex items-center gap-2 text-ios-secondary">
                <input type="checkbox" name="remember" value="1" class="checkbox"> {{ __('Remember me') }}
            </label>
            <a href="{{ route('password.request') }}" class="text-ios-blue hover:underline">{{ __('Forgot password?') }}</a>
        </div>

        <button type="submit" class="btn btn-primary w-full py-2.5">{{ __('Log in') }}</button>
    </form>
</x-layouts.guest>
