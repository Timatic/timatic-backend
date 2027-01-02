<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * @mixin \App\Models\Plan
 */
class Plan extends JsonApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'userId' => (string) $this->user_id,
            'customerId' => (string) $this->customer_id,
            'budgetId' => $this->budget_id === null ? null : (string) $this->budget_id,
            'startsOn' => $this->starts_on->toDateString(),
            'endsOn' => $this->ends_on->toDateString(),
            'minutesPerDay' => $this->minutes_per_day,
            'description' => $this->description,
            'createdAt' => $this->created_at,
            'updatedAt' => $this->updated_at,
        ];
    }
}
