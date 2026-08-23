<x-guest-layout>
    <div class="mb-6">
        <h1 class="text-lg font-semibold text-gray-900">Welcome, {{ $lecturer->name }}</h1>
        <p class="mt-1 text-sm text-gray-600">
            Set a password and your bank details to finish setting up your MUBAS Payment Claims account.
        </p>
    </div>

    <form method="POST" action="{{ route('invite.accept.store', $lecturer) }}">
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input id="password" class="block mt-1 w-full min-h-11" type="password" name="password" required autocomplete="new-password" autofocus />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password_confirmation" :value="__('Confirm password')" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full min-h-11" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="mt-6 pt-6 border-t border-gray-200">
            <p class="text-sm font-medium text-gray-700">Bank details</p>
            <p class="text-sm text-gray-500 mt-1">Where your claim payments will be sent.</p>
        </div>

        <div class="mt-4">
            <x-input-label for="bank_name" value="Bank name" />
            <x-text-input id="bank_name" class="block mt-1 w-full min-h-11" type="text" name="bank_name" :value="old('bank_name')" required placeholder="e.g. National Bank of Malawi" />
            <x-input-error :messages="$errors->get('bank_name')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="bank_branch" value="Branch" />
            <x-text-input id="bank_branch" class="block mt-1 w-full min-h-11" type="text" name="bank_branch" :value="old('bank_branch')" required placeholder="e.g. Chichiri" />
            <x-input-error :messages="$errors->get('bank_branch')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="account_number" value="Account number" />
            <x-text-input id="account_number" class="block mt-1 w-full min-h-11" type="text" inputmode="numeric" name="account_number" :value="old('account_number')" required placeholder="e.g. 1234567890" />
            <x-input-error :messages="$errors->get('account_number')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="account_holder_name" value="Account holder name" />
            <x-text-input id="account_holder_name" class="block mt-1 w-full min-h-11" type="text" name="account_holder_name" :value="old('account_holder_name', $lecturer->name)" required />
            <p class="text-xs text-gray-500 mt-1">Prefilled from your name — change this if the account is held jointly or under a different name.</p>
            <x-input-error :messages="$errors->get('account_holder_name')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-6">
            <x-primary-button class="min-h-11">
                {{ __('Set up my account') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
