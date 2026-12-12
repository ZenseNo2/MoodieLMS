<x-layouts.guest :title="__('Forgot password')">
    <form method="POST" action="{{ route('password.email') }}" class="card card-body space-y-4">
        @csrf
        <div>
            <h2 class="text-[20px] font-semibold">{{ __('Forgot password') }}</h2>
            <p class="text-[14px] text-ios-secondary">{{ __('Enter the email on your account and we will send you a reset link. No email on your account? Ask an admin to reset your password.') }}</p>
        </div>

        <x-field name="email" type="email" :label="__('Email')" autocomplete="email" required autofocus />

        <button type="submit" class="btn btn-primary w-full py-2.5">{{ __('Send reset link') }}</button>
        <a href="{{ route('login') }}" class="block text-center text-[14px] text-ios-blue hover:underline">{{ __('Back to log in') }}</a>
    </form>
</x-layouts.guest>
