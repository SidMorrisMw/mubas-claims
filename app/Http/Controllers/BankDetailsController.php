<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateBankDetailsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;

class BankDetailsController extends Controller
{
    public function update(UpdateBankDetailsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $request->user()->fill([
            'bank_name' => $validated['bank_name'] ?? null,
            'bank_branch' => $validated['bank_branch'] ?? null,
            'account_number' => isset($validated['account_number']) ? trim($validated['account_number']) : null,
            'account_holder_name' => $validated['account_holder_name'] ?? null,
        ])->save();

        return Redirect::route('profile.edit')->with('status', 'bank-details-updated');
    }
}
