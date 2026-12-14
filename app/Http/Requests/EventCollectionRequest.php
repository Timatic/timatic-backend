<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EventCollectionRequest extends FormRequest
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
            'filter.sourceId' => 'sometimes|string',
            'filter.endedAt.gt' => 'sometimes|date',
            'filter.endedAt.gte' => 'sometimes|date',
            'filter.endedAt.lt' => 'sometimes|date',
            'filter.endedAt.lte' => 'sometimes|date',
        ];
    }
}
