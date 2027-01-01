<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\DataTransferObjects\BudgetPlanningMonth;
use Illuminate\Http\Request;

/**
 * @mixin \App\DataTransferObjects\BudgetPlanning
 */
class BudgetPlanning extends JsonApiResource
{
    public function toId(Request $request): string
    {
        return "{$this->budget->id}-{$this->year}";
    }

    public function toType(Request $request): string
    {
        return 'budgetPlannings';
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'budgetId' => (string) $this->budget->id,
            'customerId' => (string) $this->budget->customer_id,
            'title' => $this->budget->activeVersion()->title,
            'renewalFrequency' => $this->budget->renewal_frequency,
            'initialMinutes' => $this->initialMinutes,
            'unusedHoursExpire' => ! $this->budget->hasRunningBalance(),
            'carriedMinutes' => $this->carriedMinutes,
            'balanceMinutes' => $this->balanceMinutes,
            'balanceDate' => $this->balanceDate->toDateString(),
            'plannedUntil' => $this->plannedUntil?->toDateString(),
            'months' => $this->months->map(fn (BudgetPlanningMonth $month): array => [
                'month' => $month->month,
                'contractMinutes' => $month->contractMinutes,
                'bookedMinutes' => $month->bookedMinutes,
                'plannedMinutes' => $month->plannedMinutes,
            ])->all(),
        ];
    }
}
