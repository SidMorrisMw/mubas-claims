<?php

namespace App\Http\Requests\Admin;

use App\Enums\Qualification;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(UserRole::class)],
            'department_code' => ['nullable', 'string', 'max:50'],
            'school_code' => ['nullable', 'string', 'max:50'],
            // Lecturer-only; ignored for any other role.
            'qualification' => ['nullable', Rule::enum(Qualification::class)],
            'timetable_username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'timetable_username')->ignore($this->route('user'))],
            'teaches_odel' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('timetable_username')) {
            $this->merge(['timetable_username' => filled($this->timetable_username) ? trim($this->timetable_username) : null]);
        }
    }
}
