<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * @mixin \App\Models\EmploymentHours
 */
class EmploymentHours extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'employmentHours';
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'userId' => (string) $this->user_id,
            'effectiveFrom' => $this->effective_from->toDateString(),
            'minutesPerWeekday' => $this->minutes_per_weekday,
        ];
    }
}
