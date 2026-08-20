<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Bank details') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ __("These are the details your claims are paid to. When you submit a claim, a copy of these details is attached to it — changing them afterwards never affects a claim that's already in review or paid.") }}
        </p>
    </header>

    <form method="post" action="{{ route('profile.bankDetails.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <div>
            <label for="bank_name" class="text-sm text-gray-700 block mb-1.5">{{ __('Bank name') }}</label>
            <input type="text" id="bank_name" name="bank_name" value="{{ old('bank_name', $user->bank_name) }}" placeholder="e.g. National Bank of Malawi" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
            @error('bank_name', 'bankDetails')
                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="bank_branch" class="text-sm text-gray-700 block mb-1.5">{{ __('Branch') }}</label>
            <input type="text" id="bank_branch" name="bank_branch" value="{{ old('bank_branch', $user->bank_branch) }}" placeholder="e.g. Chichiri" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
            @error('bank_branch', 'bankDetails')
                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="account_number" class="text-sm text-gray-700 block mb-1.5">{{ __('Account number') }}</label>
            <input type="text" id="account_number" name="account_number" inputmode="numeric" value="{{ old('account_number', $user->account_number) }}" placeholder="e.g. 1234567890" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
            @error('account_number', 'bankDetails')
                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="account_holder_name" class="text-sm text-gray-700 block mb-1.5">{{ __('Account holder name') }}</label>
            <input type="text" id="account_holder_name" name="account_holder_name" value="{{ old('account_holder_name', $user->account_holder_name ?? $user->name) }}" placeholder="Name on the account" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
            <p class="text-sm text-gray-500 mt-1">{{ __('Prefilled from your name — change this if the account is held jointly or under a different name.') }}</p>
            @error('account_holder_name', 'bankDetails')
                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center gap-4">
            <button type="submit" class="min-h-11 inline-flex items-center px-5 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">{{ __('Save bank details') }}</button>

            @if (session('status') === 'bank-details-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-gray-600"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>
