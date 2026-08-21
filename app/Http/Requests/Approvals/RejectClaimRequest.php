<?php

namespace App\Http\Requests\Approvals;

use Illuminate\Foundation\Http\FormRequest;

class RejectClaimRequest extends FormRequest
{
    protected $errorBag = 'reject';

    /**
     * The comment is mandatory — it's the only way the lecturer (and any
     * earlier approver being notified) finds out what to fix.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'comment' => ['required', 'string', 'max:2000'],
        ];
    }
}
