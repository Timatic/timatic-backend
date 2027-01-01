<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Concerns\OptionalPatchParameters;
use App\Http\Concerns\ValidatedAttributes;
use App\Models\BudgetType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class BudgetTypeRequest extends FormRequest
{
    use OptionalPatchParameters;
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
        return $this->addPatchOptionalValidation([
            'data.type' => ['required', 'in:budgetTypes'],
            'data.attributes.title' => ['bail', 'required', 'string', 'max:255', $this->givesUnusedId()],
            'data.attributes.isArchived' => ['boolean'],
            'data.attributes.renewalFrequencies' => ['present', 'array'],
            'data.attributes.renewalFrequencies.*' => ['distinct', 'in:monthly,yearly'],
            'data.attributes.hasChangeTicket' => ['boolean'],
            'data.attributes.hasSupervisor' => ['boolean'],
            'data.attributes.hasContractId' => ['boolean'],
            'data.attributes.hasTotalPrice' => ['boolean'],
            'data.attributes.ticketIsRequired' => ['boolean'],
            'data.attributes.unusedHoursExpire' => ['boolean'],
            'data.attributes.defaultTitle' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * @return Closure(string, mixed, Closure): void
     */
    private function givesUnusedId(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! $this->isMethod('POST')) {
                return;
            }

            $id = Str::slug((string) $value, '_');

            if ($id === '' || BudgetType::query()->whereKey($id)->exists()) {
                $fail(__('validation.unique', ['attribute' => 'title']));
            }
        };
    }
}
