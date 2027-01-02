<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Concerns\ValidatedAttributes;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlanRequest extends FormRequest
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
        $customerId = $this->input('data.attributes.customerId');
        $isOwnOrganization = Customer::query()->whereKey($customerId)->where('is_own_organization', true)->exists();

        return [
            'data.type' => ['required', 'in:plans'],
            'data.attributes.userId' => ['required', 'string', Rule::exists('users', 'id')->withoutTrashed()],
            'data.attributes.customerId' => ['required', 'string', Rule::exists('customers', 'id')->withoutTrashed()],
            'data.attributes.budgetId' => [
                'present',
                $isOwnOrganization ? 'nullable' : 'required',
                'string',
                Rule::exists('budgets', 'id')->where('customer_id', $customerId),
            ],
            'data.attributes.startsOn' => ['required', 'date_format:Y-m-d'],
            'data.attributes.endsOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:data.attributes.startsOn'],
            'data.attributes.minutesPerDay' => ['required', 'integer', 'between:1,1440'],
            'data.attributes.description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
