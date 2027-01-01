<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

use App\Models\Budget;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

readonly class BudgetPlanning
{
    /**
     * @param  Collection<int, BudgetPlanningMonth>  $months
     */
    public function __construct(
        public Budget $budget,
        public int $year,
        public ?CarbonImmutable $plannedUntil,
        public Collection $months,
    ) {}
}
