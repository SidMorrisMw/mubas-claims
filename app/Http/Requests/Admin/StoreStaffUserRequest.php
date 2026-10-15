<?php

namespace App\Http\Requests\Admin;

use App\Services\UserAdministration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(array_map(fn ($r) => $r->value, UserAdministration::STAFF_ROLES))],
            'department_code' => ['nullable', 'string', 'max:50'],
            'school_code' => ['nullable', 'string', 'max:50'],
        ];
    }
}
