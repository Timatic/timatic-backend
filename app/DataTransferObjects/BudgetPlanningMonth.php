<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

readonly class BudgetPlanningMonth
{
    public function __construct(
        public int $month,
        public int $startBalanceMinutes,
        public int $initialMinutes,
        public int $bookedMinutes,
        public int $plannedMinutes,
    ) {}

    public function getEndBalanceMinutes(): int
    {
        return $this->startBalanceMinutes + $this->initialMinutes - $this->bookedMinutes - $this->plannedMinutes;
    }
}
