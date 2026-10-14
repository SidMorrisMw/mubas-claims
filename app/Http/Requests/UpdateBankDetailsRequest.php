<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBankDetailsRequest extends FormRequest
{
    /**
     * Kept separate from the profile-information form's errors so both
     * sections can be redisplayed independently on the same page.
     */
    protected $errorBag = 'bankDetails';

    public function authorize(): bool
    {
        return $this->user()?->canOwnClaims() ?? false;
    }

    /**
     * All four fields are required together — required_with on every
     * field against the other three means "any one present makes all
     * four required," so a partial fill is rejected but leaving all four
     * blank (clearing bank details) is allowed.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'bank_name' => ['nullable', 'string', 'max:255', 'required_with:bank_branch,account_number,account_holder_name'],
            'bank_branch' => ['nullable', 'string', 'max:255', 'required_with:bank_name,account_number,account_holder_name'],
            'account_number' => ['nullable', 'string', 'max:50', 'regex:/^[0-9\s\-]+$/', 'required_with:bank_name,bank_branch,account_holder_name'],
            'account_holder_name' => ['nullable', 'string', 'max:255', 'required_with:bank_name,bank_branch,account_number'],
        ];
    }
}
