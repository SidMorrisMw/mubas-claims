<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSignatureRequest extends FormRequest
{
    protected $errorBag = 'signature';

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'signature' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:2048'],
        ];
    }
}
