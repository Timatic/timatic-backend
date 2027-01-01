<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

use Carbon\CarbonImmutable;

readonly class BudgetPlanningMonth
{
    public function __construct(
        public int $budgetId,
        public int $year,
        public int $month,
        public int $plannedMinutes,
        public ?CarbonImmutable $lastPlannedDate,
    ) {}
}
