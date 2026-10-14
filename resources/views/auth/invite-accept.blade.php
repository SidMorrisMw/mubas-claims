<x-auth-card-layout title="Set Up Account">
    <div class="text-center">
        <h1 class="text-lg font-semibold text-gray-900">Welcome, {{ $lecturer->name }}</h1>
        <p class="mt-1 text-sm text-gray-600">Set a password to finish setting up your account.</p>
    </div>

    <form method="POST" action="{{ route('invite.accept.store', $lecturer) }}" class="space-y-4 mt-6">
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <div class="space-y-1.5">
            <label for="password" class="text-sm text-gray-700 block">{{ __('Password') }}</label>
            <input type="password" id="password" name="password" class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all" required autofocus autocomplete="new-password">
            <x-input-error :messages="$errors->get('password')" class="mt-1" />
        </div>

        <div class="space-y-1.5">
            <label for="password_confirmation" class="text-sm text-gray-700 block">{{ __('Confirm password') }}</label>
            <input type="password" id="password_confirmation" name="password_confirmation" class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all" required autocomplete="new-password">
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1" />
        </div>

        <button type="submit" class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold py-3 px-4 rounded-md shadow-sm transition-colors active:scale-[0.99] cursor-pointer">
            {{ __('Set up my account') }}
        </button>
    </form>
</x-auth-card-layout>
