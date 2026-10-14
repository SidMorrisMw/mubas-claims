<x-auth-card-layout title="Set Up Account">
    <div class="text-center">
        <h1 class="text-lg font-semibold text-gray-900">Welcome, {{ $lecturer->name }}</h1>
        <p class="mt-1 text-sm text-gray-600">
            Set a password and your bank details to finish setting up your MUBAS Payment Claims account.
        </p>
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

        <div class="pt-4 border-t border-gray-200">
            <p class="text-sm font-medium text-gray-700">Bank details</p>
            <p class="text-sm text-gray-500 mt-1">Where your claim payments will be sent.</p>
        </div>

        <div class="space-y-1.5">
            <label for="bank_name" class="text-sm text-gray-700 block">Bank name</label>
            <input type="text" id="bank_name" name="bank_name" value="{{ old('bank_name') }}" class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all" required placeholder="e.g. National Bank of Malawi">
            <x-input-error :messages="$errors->get('bank_name')" class="mt-1" />
        </div>

        <div class="space-y-1.5">
            <label for="bank_branch" class="text-sm text-gray-700 block">Branch</label>
            <input type="text" id="bank_branch" name="bank_branch" value="{{ old('bank_branch') }}" class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all" required placeholder="e.g. Chichiri">
            <x-input-error :messages="$errors->get('bank_branch')" class="mt-1" />
        </div>

        <div class="space-y-1.5">
            <label for="account_number" class="text-sm text-gray-700 block">Account number</label>
            <input type="text" id="account_number" name="account_number" inputmode="numeric" value="{{ old('account_number') }}" class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all" required placeholder="e.g. 1234567890">
            <x-input-error :messages="$errors->get('account_number')" class="mt-1" />
        </div>

        <div class="space-y-1.5">
            <label for="account_holder_name" class="text-sm text-gray-700 block">Account holder name</label>
            <input type="text" id="account_holder_name" name="account_holder_name" value="{{ old('account_holder_name', $lecturer->name) }}" class="w-full min-h-11 bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all" required>
            <p class="text-xs text-gray-500">Prefilled from your name. Change this if the account is held jointly or under a different name.</p>
            <x-input-error :messages="$errors->get('account_holder_name')" class="mt-1" />
        </div>

        <button type="submit" class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold py-3 px-4 rounded-md shadow-sm transition-colors active:scale-[0.99] cursor-pointer">
            {{ __('Set up my account') }}
        </button>
    </form>
</x-auth-card-layout>
