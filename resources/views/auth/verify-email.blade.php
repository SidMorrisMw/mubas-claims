<x-auth-card-layout title="Verify Email">
    <x-slot name="heading">Verify your email address</x-slot>

    <p class="text-sm text-gray-600 mb-5">
        {{ __("Thanks for signing up! Before getting started, verify your email address by clicking the link we emailed you. Didn't get it? We can send another.") }}
    </p>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-4 text-sm font-medium text-green-600 text-center">
            {{ __('A new verification link has been sent to the email address you provided.') }}
        </div>
    @endif

    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
        <form method="POST" action="{{ route('verification.send') }}" class="w-full sm:w-auto">
            @csrf
            <button
                type="submit"
                class="w-full sm:w-auto min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold py-3 px-5 rounded-md shadow-sm transition-colors active:scale-[0.99] cursor-pointer"
            >
                {{ __('Resend Verification Email') }}
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="w-full sm:w-auto">
            @csrf
            <button
                type="submit"
                class="w-full sm:w-auto min-h-11 inline-flex items-center justify-center text-sm text-gray-600 hover:text-gray-900 font-medium cursor-pointer"
            >
                {{ __('Log Out') }}
            </button>
        </form>
    </div>
</x-auth-card-layout>
