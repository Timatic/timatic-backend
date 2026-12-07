<?php

namespace App\Http\Requests;

use App\Http\Concerns\OptionalPatchParameters;
use App\Http\Concerns\ValidatedAttributes;
use App\Models\Budget;
use App\Models\Event;
use App\Models\Source;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class EventRequest extends FormRequest
{
    use OptionalPatchParameters;
    use ValidatedAttributes;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $latestAcceptableTime = Carbon::now()->addMinutes(Event::CLOCK_SKEW_TOLERANCE_MINUTES)->toDateTimeString();

        return $this->addPatchOptionalValidation([
            'data.type' => ['required', 'in:events'],
            'data.attributes.sourceId' => ['required', 'string', 'exists:'.Source::class.',id'],
            'data.attributes.userId' => [
                'string',
                'exists:'.User::class.',id',
                'required_without:data.attributes.userExternalId',
            ],
            'data.attributes.userExternalId' => [
                'string',
                'exists:'.User::class.',external_id',
                'required_without:data.attributes.userId',
            ],
            'data.attributes.externalId' => ['string', 'max:255'],
            'data.attributes.budgetId' => ['integer', 'exists:'.Budget::class.',id'],
            'data.attributes.ticketId' => ['string'],
            'data.attributes.ticketNumber' => [],
            'data.attributes.ticketType' => [],
            'data.attributes.title' => [],
            'data.attributes.description' => [],
            'data.attributes.metaData' => ['nullable', 'array'],
            'data.attributes.customerId' => ['string', 'exists:customers,id'],
            'data.attributes.customerExternalId' => ['string'],
            'data.attributes.eventTypeId' => ['required', 'string'],
            'data.attributes.startedAt' => [
                'bail',
                'required_without:data.attributes.endedAt',
                'date',
                'before_or_equal:'.$latestAcceptableTime,
            ],
            'data.attributes.endedAt' => [
                'bail',
                'required_without:data.attributes.startedAt',
                'date',
                'before_or_equal:'.$latestAcceptableTime,
                function (string $attribute, mixed $value, Closure $fail): void {
                    $startedAt = $this->input('data.attributes.startedAt');

                    if (! is_string($startedAt) || ! is_string($value)) {
                        return;
                    }

                    $startedAt = Carbon::parse($startedAt);
                    $endedAt = Carbon::parse($value);

                    if ($endedAt->isBefore($startedAt)) {
                        $fail('An event may not end before it started.');

                        return;
                    }

                    if ($startedAt->diffInHours($endedAt) > Event::MAX_DURATION_HOURS) {
                        $fail('An event may not span more than '.Event::MAX_DURATION_HOURS.' hours.');
                    }
                },
            ],
            'data.attributes.isInternal' => ['boolean'],
        ]);
    }
}
