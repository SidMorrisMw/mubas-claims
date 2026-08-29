<x-auth-card-layout title="Reset Password">
    <x-slot name="heading">Choose a new password</x-slot>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div class="space-y-1.5">
            <label for="email" class="text-sm text-gray-700 block">{{ __('Email') }}</label>
            <input
                type="email"
                id="email"
                name="email"
                value="{{ old('email', $request->email) }}"
                class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all"
                required
                autofocus
                autocomplete="username"
            >
            <x-input-error :messages="$errors->get('email')" class="mt-1" />
        </div>

        <div class="space-y-1.5">
            <label for="password" class="text-sm text-gray-700 block">{{ __('Password') }}</label>
            <input
                type="password"
                id="password"
                name="password"
                class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all"
                required
                autocomplete="new-password"
            >
            <x-input-error :messages="$errors->get('password')" class="mt-1" />
        </div>

        <div class="space-y-1.5">
            <label for="password_confirmation" class="text-sm text-gray-700 block">{{ __('Confirm Password') }}</label>
            <input
                type="password"
                id="password_confirmation"
                name="password_confirmation"
                class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all"
                required
                autocomplete="new-password"
            >
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1" />
        </div>

        <button
            type="submit"
            class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold py-3 px-4 rounded-md shadow-sm transition-colors active:scale-[0.99] cursor-pointer"
        >
            {{ __('Reset Password') }}
        </button>
    </form>

    <x-slot name="footer">
        <a href="{{ route('login') }}" class="text-sm text-[#148bc2] hover:underline font-medium">{{ __('Back to sign in') }}</a>
    </x-slot>
</x-auth-card-layout>
