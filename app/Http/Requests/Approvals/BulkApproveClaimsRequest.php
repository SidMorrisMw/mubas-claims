<?php

namespace App\Http\Requests\Approvals;

use Illuminate\Foundation\Http\FormRequest;

class BulkApproveClaimsRequest extends FormRequest
{
    /**
     * Shape only — this never establishes that the user may act on any
     * given ID. That's re-checked per claim in ClaimBulkApprovalService,
     * since it needs a database lookup per ID, not a static rule.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'claim_ids' => ['required', 'array', 'min:1'],
            'claim_ids.*' => ['integer'],
        ];
    }
}
