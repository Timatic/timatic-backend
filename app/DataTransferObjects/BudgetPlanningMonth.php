<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

readonly class BudgetPlanningMonth
{
    public function __construct(
        public int $month,
        public ?int $contractMinutes,
        public int $bookedMinutes,
        public int $plannedMinutes,
    ) {}

    public function getRemainingMinutes(): int
    {
        return (int) $this->contractMinutes - $this->bookedMinutes - $this->plannedMinutes;
    }
}
