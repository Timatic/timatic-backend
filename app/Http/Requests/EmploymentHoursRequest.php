<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Concerns\ValidatedAttributes;
use App\Models\EmploymentHours;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmploymentHoursRequest extends FormRequest
{
    use ValidatedAttributes;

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
            'data.type' => ['required', 'in:employmentHours'],
            'data.attributes.userId' => ['required', 'string', Rule::exists('users', 'id')->withoutTrashed()],
            'data.attributes.effectiveFrom' => [
                'required',
                'date_format:Y-m-d',
                Rule::unique(EmploymentHours::class, 'effective_from')
                    ->where('user_id', $this->input('data.attributes.userId'))
                    ->ignore($this->route('employmentHours')),
            ],
            'data.attributes.minutesPerWeekday' => ['required', 'list', 'size:7'],
            'data.attributes.minutesPerWeekday.*' => ['required', 'integer', 'between:0,1440'],
        ];
    }
}
