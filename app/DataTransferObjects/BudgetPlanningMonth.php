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
        public int $startBalanceMinutes,
        public int $initialMinutes,
        public int $bookedMinutes,
        public int $plannedMinutes,
        public ?CarbonImmutable $lastPlannedDate,
    ) {}

    public function getEndBalanceMinutes(): int
    {
        return $this->startBalanceMinutes + $this->initialMinutes - $this->bookedMinutes - $this->plannedMinutes;
    }
}
