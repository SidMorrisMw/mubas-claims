<x-auth-card-layout title="Confirm Password">
    <x-slot name="heading">Confirm your password</x-slot>

    <p class="text-sm text-gray-600 mb-5">
        {{ __('This is a secure area. Please confirm your password before continuing.') }}
    </p>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-4">
        @csrf

        <div class="space-y-1.5">
            <label for="password" class="text-sm text-gray-700 block">{{ __('Password') }}</label>
            <input
                type="password"
                id="password"
                name="password"
                class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all"
                required
                autofocus
                autocomplete="current-password"
            >
            <x-input-error :messages="$errors->get('password')" class="mt-1" />
        </div>

        <button
            type="submit"
            class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold py-3 px-4 rounded-md shadow-sm transition-colors active:scale-[0.99] cursor-pointer"
        >
            {{ __('Confirm') }}
        </button>
    </form>
</x-auth-card-layout>
