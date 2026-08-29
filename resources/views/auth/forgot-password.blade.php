<x-auth-card-layout title="Forgot Password">
    <x-slot name="heading">Forgot your password?</x-slot>

    <p class="text-sm text-gray-600 mb-5">
        {{ __("No problem. Enter your email address below and we'll email you a link to reset it.") }}
    </p>

    <x-auth-session-status class="mb-4 text-center" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf

        <div class="space-y-1.5">
            <label for="email" class="text-sm text-gray-700 block">{{ __('Email') }}</label>
            <input
                type="email"
                id="email"
                name="email"
                value="{{ old('email') }}"
                placeholder="staffid-lastname@mubas.ac.mw"
                class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all"
                required
                autofocus
                autocomplete="username"
            >
            <x-input-error :messages="$errors->get('email')" class="mt-1" />
        </div>

        <button
            type="submit"
            class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold py-3 px-4 rounded-md shadow-sm transition-colors active:scale-[0.99] cursor-pointer"
        >
            {{ __('Email Password Reset Link') }}
        </button>
    </form>

    <x-slot name="footer">
        <a href="{{ route('login') }}" class="text-sm text-[#148bc2] hover:underline font-medium">{{ __('Back to sign in') }}</a>
    </x-slot>
</x-auth-card-layout>
