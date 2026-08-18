<?php

namespace App\Http\Requests\Admin;

use App\Enums\Qualification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreHourlyRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'qualification' => ['required', Rule::enum(Qualification::class)],
            'rate_per_hour' => ['required', 'numeric', 'min:0.01'],
            'effective_from' => ['required', 'date'],
            'confirm_past_date' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * effective_from in the past is only allowed once explicitly confirmed —
     * a plain validation rule can't express "unless confirmed", so this
     * runs as an after-hook instead.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $effectiveFrom = $this->input('effective_from');

            if (! $effectiveFrom) {
                return;
            }

            $isPast = Carbon::parse($effectiveFrom)->startOfDay()->lt(Carbon::today());

            if ($isPast && ! $this->boolean('confirm_past_date')) {
                $validator->errors()->add(
                    'effective_from',
                    'This date is in the past. Tick the confirmation box below if you meant to backdate this rate.'
                );
            }
        });
    }
}
