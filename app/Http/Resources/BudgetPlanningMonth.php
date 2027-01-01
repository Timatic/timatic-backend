<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * @mixin \App\DataTransferObjects\BudgetPlanningMonth
 */
class BudgetPlanningMonth extends JsonApiResource
{
    public function toId(Request $request): string
    {
        return "{$this->budgetId}-{$this->year}-{$this->month}";
    }

    public function toType(Request $request): string
    {
        return 'budgetPlanningMonths';
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'budgetId' => (string) $this->budgetId,
            'year' => $this->year,
            'month' => $this->month,
            'startBalanceMinutes' => $this->startBalanceMinutes,
            'initialMinutes' => $this->initialMinutes,
            'bookedMinutes' => $this->bookedMinutes,
            'plannedMinutes' => $this->plannedMinutes,
            'lastPlannedDate' => $this->lastPlannedDate?->toDateString(),
        ];
    }
}
