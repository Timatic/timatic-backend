<?php

declare(strict_types=1);

namespace App\Services;

use App\DataTransferObjects\BudgetPlanning;
use App\DataTransferObjects\BudgetPlanningMonth;
use App\Models\Budget;
use App\Models\Period;
use App\Models\Plan;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class BudgetPlanningService
{
    /**
     * @return Collection<int, BudgetPlanning>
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

        $bookedMinutes = $this->getBookedMinutesPerMonth($budgets->modelKeys(), $yearStart);
        $plannedMinutes = $this->getPlannedMinutesPerDay($budgets->modelKeys());

        return $budgets->toBase()->map(fn (Budget $budget): BudgetPlanning => $this->createPlanning(
            $budget,
            $yearStart,
            $bookedMinutes->get($budget->id),
            $plannedMinutes->get($budget->id, new Collection),
        ));
    }

    /**
     * @param  Collection<string, int>  $plannedMinutes
     */
    private function createPlanning(Budget $budget, CarbonImmutable $yearStart, ?stdClass $bookedMinutes, Collection $plannedMinutes): BudgetPlanning
    {
        $periods = $budget->periodsUntil(Carbon::instance($yearStart->addYear()));
        $months = $this->createMonths($budget, $periods, $yearStart, $bookedMinutes, $plannedMinutes);

        return $budget->renewal_frequency === 'monthly'
            ? $this->createMonthlyPlanning($budget, $periods, $months, $yearStart, $bookedMinutes, $plannedMinutes)
            : $this->createPeriodPlanning($budget, $periods, $months, $yearStart, $plannedMinutes);
    }

    /**
     * @param  Collection<int, Period>  $periods
     * @param  Collection<string, int>  $plannedMinutes
     * @return Collection<int, BudgetPlanningMonth>
     */
    private function createMonths(Budget $budget, Collection $periods, CarbonImmutable $yearStart, ?stdClass $bookedMinutes, Collection $plannedMinutes): Collection
    {
        $startsThisYear = $budget->started_at->greaterThanOrEqualTo($yearStart);
        $endsThisYear = $this->getEnd($budget)->lessThanOrEqualTo($yearStart->addYear());

        $firstMonth = $startsThisYear ? $this->toLocal($budget->started_at)->month : 1;
        $lastMonth = $endsThisYear ? max($firstMonth, $this->getEnd($budget)->subSecond()->month) : 12;

        return (new Collection(range($firstMonth, $lastMonth)))->map(function (int $month) use ($budget, $periods, $yearStart, $bookedMinutes, $plannedMinutes, $startsThisYear, $endsThisYear, $firstMonth, $lastMonth): BudgetPlanningMonth {
            $includesEarlier = $startsThisYear && $month === $firstMonth;
            $includesLater = $endsThisYear && $month === $lastMonth;
            $monthStart = $yearStart->addMonths($month - 1);
            $monthEnd = $monthStart->addMonth();

            $monthsBooked = new Collection(range($includesEarlier ? 0 : $month, $includesLater ? 13 : $month));

            return new BudgetPlanningMonth(
                month: $month,
                initialMinutes: $budget->renewal_frequency === 'monthly'
                    ? (int) $periods
                        ->filter(fn (Period $period): bool => $this->toLocal($period->getStartDate())->isSameMonth($monthStart))
                        ->sum(fn (Period $period): int => $period->getInitialMinutes())
                    : null,
                bookedMinutes: (int) $monthsBooked->sum(fn (int $index): int => (int) ($bookedMinutes->{"minutes_{$index}"} ?? 0)),
                plannedMinutes: $this->sumPlannedMinutes($plannedMinutes, $includesEarlier ? null : $monthStart, $includesLater ? null : $monthEnd),
            );
        });
    }

    /**
     * @param  Collection<int, Period>  $periods
     * @param  Collection<int, BudgetPlanningMonth>  $months
     * @param  Collection<string, int>  $plannedMinutes
     */
    private function createMonthlyPlanning(Budget $budget, Collection $periods, Collection $months, CarbonImmutable $yearStart, ?stdClass $bookedMinutes, Collection $plannedMinutes): BudgetPlanning
    {
        $plannedUntil = $this->getLastPlannedDate($plannedMinutes, $yearStart, $yearStart->addYear());
        $referenceMonth = min(max($this->getReferenceDate($yearStart)->month, $months->min('month')), $months->max('month'));
        $balanceMonth = $plannedUntil === null ? $referenceMonth : min(max($plannedUntil->month, $referenceMonth), $months->max('month'));
        $monthsInBalance = $months->where('month', $budget->hasRunningBalance() ? '<=' : '=', $balanceMonth);

        $carriedMinutes = $budget->hasRunningBalance() && $budget->started_at->isBefore($yearStart)
            ? $this->sumInitialMinutesBefore($periods, $yearStart) - (int) ($bookedMinutes->minutes_0 ?? 0) - $this->sumPlannedMinutes($plannedMinutes, null, $yearStart)
            : null;

        return new BudgetPlanning(
            budget: $budget,
            year: $yearStart->year,
            months: $months,
            initialMinutes: $budget->activeVersion(Carbon::instance($yearStart->setMonth($referenceMonth)))->initial_minutes,
            carriedMinutes: $carriedMinutes,
            balanceMinutes: (int) $carriedMinutes + (int) $monthsInBalance->sum(fn (BudgetPlanningMonth $month): int => $month->getRemainingMinutes()),
            balanceDate: $yearStart->setMonth($balanceMonth)->endOfMonth()->min($this->getEnd($budget)),
            plannedUntil: $plannedUntil,
        );
    }

    /**
     * @param  Collection<int, Period>  $periods
     * @param  Collection<int, BudgetPlanningMonth>  $months
     * @param  Collection<string, int>  $plannedMinutes
     */
    private function createPeriodPlanning(Budget $budget, Collection $periods, Collection $months, CarbonImmutable $yearStart, Collection $plannedMinutes): BudgetPlanning
    {
        $referenceDate = $this->getLastPlannedDate($plannedMinutes, $yearStart, $yearStart->addYear()) ?? $this->getReferenceDate($yearStart);

        /** @var Period $period */
        $period = $periods->last(fn (Period $period): bool => $period->getStartDate()->lessThanOrEqualTo($referenceDate)) ?? $periods->first();

        $periodStart = $period === $periods->first() ? null : $this->toLocal($period->getStartDate());
        $periodEnd = $this->toLocal($period->getEndDate())->min($this->getEnd($budget));
        $usedUntil = $periodEnd->equalTo($this->getEnd($budget)) ? null : $periodEnd->addSecond();

        $carriedMinutes = $budget->hasRunningBalance() && $periodStart !== null
            ? $this->sumInitialMinutesBefore($periods, $periodStart) - $this->getUsedMinutes($budget, $plannedMinutes, null, $periodStart)
            : null;

        return new BudgetPlanning(
            budget: $budget,
            year: $yearStart->year,
            months: $months,
            initialMinutes: $period->getInitialMinutes(),
            carriedMinutes: $carriedMinutes,
            balanceMinutes: $period->getInitialMinutes() + (int) $carriedMinutes - $this->getUsedMinutes($budget, $plannedMinutes, $periodStart, $usedUntil),
            balanceDate: $periodEnd,
            plannedUntil: $this->getLastPlannedDate($plannedMinutes, $periodStart, $usedUntil),
        );
    }

    /**
     * @param  array<int, int>  $budgetIds
     * @return Collection<int, stdClass>
     */
    private function getBookedMinutesPerMonth(array $budgetIds, CarbonImmutable $yearStart): Collection
    {
        $query = $this->bookedEntries()
            ->whereIn('budget_id', $budgetIds)
            ->select('budget_id')
            ->groupBy('budget_id')
            ->selectRaw('sum(case when started_at < ? then minutes_spent else 0 end) as minutes_0', [$yearStart->utc()])
            ->selectRaw('sum(case when started_at >= ? then minutes_spent else 0 end) as minutes_13', [$yearStart->addYear()->utc()]);

        foreach (range(1, 12) as $month) {
            $monthStart = $yearStart->addMonths($month - 1);

            $query->selectRaw(
                "sum(case when started_at >= ? and started_at < ? then minutes_spent else 0 end) as minutes_{$month}",
                [$monthStart->utc(), $monthStart->addMonth()->utc()],
            );
        }

        return $query->get()->keyBy('budget_id');
    }

    /**
     * @param  array<int, int>  $budgetIds
     * @return Collection<int, Collection<string, int>>
     */
    private function getPlannedMinutesPerDay(array $budgetIds): Collection
    {
        $today = $this->getToday();

        return Plan::query()
            ->whereIn('budget_id', $budgetIds)
            ->where('ends_on', '>=', $today->toDateString())
            ->whereHas('user')
            ->with('user.employmentHours')
            ->get()
            ->toBase()
            ->groupBy('budget_id')
            ->map(function (Collection $plans) use ($today): Collection {
                /** @var array<string, int> $minutesPerDay */
                $minutesPerDay = [];

                foreach ($plans as $plan) {
                    $day = CarbonImmutable::parse(max($plan->starts_on->toDateString(), $today->toDateString()));

                    for (; $day->lessThanOrEqualTo($plan->ends_on); $day = $day->addDay()) {
                        $date = $day->toDateString();
                        $minutesPerDay[$date] = ($minutesPerDay[$date] ?? 0) + min($plan->minutes_per_day, $plan->user->getEmploymentMinutesOn($day));
                    }
                }

                return new Collection($minutesPerDay);
            });
    }

    /**
     * @param  Collection<string, int>  $plannedMinutes
     */
    private function getUsedMinutes(Budget $budget, Collection $plannedMinutes, ?CarbonImmutable $from, ?CarbonImmutable $until): int
    {
        $bookedMinutes = $this->bookedEntries()
            ->where('budget_id', $budget->id)
            ->when($from, fn (Builder $query, CarbonImmutable $from) => $query->where('started_at', '>=', $from->utc()))
            ->when($until, fn (Builder $query, CarbonImmutable $until) => $query->where('started_at', '<', $until->utc()))
            ->sum('minutes_spent');

        return (int) $bookedMinutes + $this->sumPlannedMinutes($plannedMinutes, $from, $until);
    }

    private function bookedEntries(): Builder
    {
        return DB::table('entries')
            ->where('is_internal', false)
            ->whereNull('deleted_at')
            ->where(fn (Builder $query) => $query
                ->where('started_at', '<', $this->getToday()->utc())
                ->orWhere('entry_type', 'custom'));
    }

    /**
     * @param  Collection<string, int>  $plannedMinutes
     */
    private function sumPlannedMinutes(Collection $plannedMinutes, ?CarbonImmutable $from, ?CarbonImmutable $until): int
    {
        return (int) $this->filterPlannedMinutes($plannedMinutes, $from, $until)->sum();
    }

    /**
     * @param  Collection<string, int>  $plannedMinutes
     */
    private function getLastPlannedDate(Collection $plannedMinutes, ?CarbonImmutable $from, ?CarbonImmutable $until): ?CarbonImmutable
    {
        $date = $this->filterPlannedMinutes($plannedMinutes, $from, $until)->filter()->keys()->max();

        return $date === null ? null : CarbonImmutable::parse($date, config('timatic.preferred_timezone'));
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

    /**
     * @param  Collection<int, Period>  $periods
     */
    private function sumInitialMinutesBefore(Collection $periods, CarbonImmutable $date): int
    {
        return (int) $periods
            ->filter(fn (Period $period): bool => $period->getStartDate()->isBefore($date))
            ->sum(fn (Period $period): int => $period->getInitialMinutes());
    }

    private function getReferenceDate(CarbonImmutable $yearStart): CarbonImmutable
    {
        return $yearStart->year === $this->getToday()->year ? $this->getToday() : $yearStart->endOfYear();
    }

    private function getEnd(Budget $budget): CarbonImmutable
    {
        return $this->toLocal($budget->archived_at?->min($budget->ended_at) ?? $budget->ended_at);
    }

    private function getToday(): CarbonImmutable
    {
        return CarbonImmutable::today(config('timatic.preferred_timezone'));
    }

    private function toLocal(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::instance($date)->setTimezone(config('timatic.preferred_timezone'));
    }
}
