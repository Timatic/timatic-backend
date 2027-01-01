<?php

declare(strict_types=1);

namespace App\Services;

use App\DataTransferObjects\BudgetPlanningMonth;
use App\Models\Budget;
use App\Models\Plan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class BudgetPlanningService
{
    /**
     * @return Collection<int, BudgetPlanningMonth>
     */
    public function forYear(int $year): Collection
    {
        $yearStart = CarbonImmutable::parse("{$year}-01-01", config('timatic.preferred_timezone'));

        $budgets = Budget::query()
            ->where('started_at', '<', $yearStart->addYear()->utc())
            ->where('ended_at', '>', $yearStart->utc())
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhere('archived_at', '>', $yearStart->utc()))
            ->orderBy('id')
            ->get();

        $plannedMinutes = $this->getPlannedMinutesPerDay($budgets->modelKeys());

        return $budgets->toBase()->flatMap(fn (Budget $budget): Collection => $this->createMonths(
            $budget,
            $yearStart,
            $plannedMinutes->get($budget->id, new Collection),
        ));
    }

    /**
     * @param  Collection<string, int>  $plannedMinutes
     * @return Collection<int, BudgetPlanningMonth>
     */
    private function createMonths(Budget $budget, CarbonImmutable $yearStart, Collection $plannedMinutes): Collection
    {
        $startsThisYear = $budget->started_at->greaterThanOrEqualTo($yearStart);
        $endsThisYear = $this->getEnd($budget)->lessThanOrEqualTo($yearStart->addYear());

        $firstMonth = $startsThisYear ? $this->toLocal($budget->started_at)->month : 1;
        $lastMonth = $endsThisYear ? max($firstMonth, $this->getEnd($budget)->subSecond()->month) : 12;

        return (new Collection(range($firstMonth, $lastMonth)))->map(function (int $month) use ($budget, $yearStart, $plannedMinutes, $startsThisYear, $endsThisYear, $firstMonth, $lastMonth): BudgetPlanningMonth {
            $monthStart = $yearStart->addMonths($month - 1);
            $countedFrom = $startsThisYear && $month === $firstMonth ? null : $monthStart;
            $countedUntil = $endsThisYear && $month === $lastMonth ? null : $monthStart->addMonth();
            $minutesPerDay = $this->filterPlannedMinutes($plannedMinutes, $countedFrom, $countedUntil);
            $lastPlannedDate = $minutesPerDay->keys()->max();

            return new BudgetPlanningMonth(
                budgetId: $budget->id,
                year: $yearStart->year,
                month: $month,
                plannedMinutes: (int) $minutesPerDay->sum(),
                lastPlannedDate: $lastPlannedDate === null ? null : CarbonImmutable::parse($lastPlannedDate, config('timatic.preferred_timezone')),
            );
        });
    }

    /**
     * @param  array<int, int>  $budgetIds
     * @return Collection<int, Collection<string, int>>
     */
    private function getPlannedMinutesPerDay(array $budgetIds): Collection
    {
        $tomorrow = CarbonImmutable::tomorrow(config('timatic.preferred_timezone'));

        return Plan::query()
            ->whereIn('budget_id', $budgetIds)
            ->where('ends_on', '>=', $tomorrow->toDateString())
            ->whereHas('user')
            ->with('user.employmentHours')
            ->get()
            ->toBase()
            ->groupBy('budget_id')
            ->map(function (Collection $plans) use ($tomorrow): Collection {
                /** @var array<string, int> $minutesPerDay */
                $minutesPerDay = [];

                foreach ($plans as $plan) {
                    $day = CarbonImmutable::parse(max($plan->starts_on->toDateString(), $tomorrow->toDateString()));

                    for (; $day->lessThanOrEqualTo($plan->ends_on); $day = $day->addDay()) {
                        $date = $day->toDateString();
                        $minutes = min($plan->minutes_per_day, $plan->user->getEmploymentMinutesOn($day));

                        if ($minutes > 0) {
                            $minutesPerDay[$date] = ($minutesPerDay[$date] ?? 0) + $minutes;
                        }
                    }
                }

                return new Collection($minutesPerDay);
            });
    }

    /**
     * @param  Collection<string, int>  $plannedMinutes
     * @return Collection<string, int>
     */
    private function filterPlannedMinutes(Collection $plannedMinutes, ?CarbonImmutable $from, ?CarbonImmutable $until): Collection
    {
        return $plannedMinutes->filter(fn (int $minutes, string $date): bool => ($from === null || $date >= $from->toDateString())
            && ($until === null || $date < $until->toDateString()));
    }

    private function getEnd(Budget $budget): CarbonImmutable
    {
        return $this->toLocal($budget->archived_at?->min($budget->ended_at) ?? $budget->ended_at);
    }

    private function toLocal(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::instance($date)->setTimezone(config('timatic.preferred_timezone'));
    }
}
