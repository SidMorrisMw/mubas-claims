<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Signature') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            @if ($user->isLecturer())
                {{ __('Shown on the claim form PDF. This image is presentation only — the record of your submission is what actually submits a claim, so you can still submit without one.') }}
            @else
                {{ __('Shown on claims you approve. This image is presentation only — the record of your decision is what actually approves a claim, so you can still approve without one.') }}
            @endif
        </p>
    </header>

    <div class="mt-6 space-y-4">
        @if ($user->signature_path)
            <div>
                <p class="text-sm text-gray-700 mb-2">{{ __('Current signature') }}</p>
                <img src="{{ route('signatures.show', $user) }}" alt="Your signature" class="h-16 max-w-xs object-contain border border-gray-100 rounded-md bg-[#f7f9fd] p-2">
            </div>
        @else
            <p class="text-sm text-amber-700 bg-amber-50 border border-amber-100 rounded-md px-3.5 py-2.5">
                @if ($user->isLecturer())
                    {{ __("You haven't uploaded a signature yet. This is optional — you can still submit a claim without one.") }}
                @else
                    {{ __("You haven't uploaded a signature yet. This is optional — you can still approve claims without one.") }}
                @endif
            </p>
        @endif

        <form method="post" action="{{ route('profile.signature.update') }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            @method('patch')

            <div>
                <label for="signature" class="text-sm text-gray-700 block mb-1.5">{{ $user->signature_path ? __('Replace signature') : __('Upload signature') }}</label>
                <input type="file" id="signature" name="signature" accept=".png,.jpg,.jpeg" class="w-full text-sm text-gray-600 file:min-h-11 file:mr-3 file:px-4 file:rounded-md file:border-0 file:bg-[#eef1f8] file:text-gray-700 file:text-sm file:font-medium file:cursor-pointer">
                <p class="text-sm text-gray-500 mt-1">{{ __('PNG or JPG, up to 2MB.') }}</p>
                @error('signature', 'signature')
                    <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="min-h-11 inline-flex items-center px-5 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">{{ __('Save signature') }}</button>

            @if (session('status') === 'signature-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-gray-600 inline-block ml-2"
                >{{ __('Saved.') }}</p>
            @endif
        </form>
    </div>
</section>
