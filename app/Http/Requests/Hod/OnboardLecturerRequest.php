<?php

namespace App\Http\Requests\Hod;

use App\Enums\Qualification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OnboardLecturerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * name is only collected when there's no timetable record to take it
     * from — the read-only case takes the name from that record instead,
     * never from user input. timetable_username, when present, is
     * re-verified server-side against the HOD's own department before
     * anything is created.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'timetable_username' => ['nullable', 'string'],
            'name' => ['required_without:timetable_username', 'nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'qualification' => ['required', Rule::enum(Qualification::class)],
            'teaches_odel' => ['sometimes', 'boolean'],
        ];
    }
}
