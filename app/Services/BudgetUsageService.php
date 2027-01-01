<?php

namespace App\Services;

use App\DataTransferObjects\BudgetMutation;
use App\Models\Budget;
use App\Models\Period;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnexpectedValueException;

class BudgetUsageService
{
    /**
     * @return Collection|BudgetMutation[]
     */
    public function get(Carbon $month): Collection
    {
        $startOfMonth = $month->clone()->setTimezone(config('timatic.preferred_timezone'))->startOfMonth()->utc();
        $startOfNextMonth = $month->clone()->setTimezone(config('timatic.preferred_timezone'))->startOfMonth()->addMonth()->utc();

        $budgets = Budget::query()
            ->where('ended_at', '>', $startOfMonth)
            ->where('started_at', '<', $startOfNextMonth)
            ->where(function (Builder $query) use ($startOfMonth) {
                $query->whereNull('archived_at')
                    ->orWhere(function (Builder $query) use ($startOfMonth) {
                        $query->Where('archived_at', '>', $startOfMonth)
                            ->whereRaw('archived_at > started_at');
                    });
            })
            ->orderBy('id')
            ->get();

        $budgetMutations = new Collection;

        foreach ($budgets as $budget) {
            /** @var Budget $budget */
            $budgetMutation = new BudgetMutation($budget);

            $firstPeriod = $budget->periods()->first()
                ?? throw new UnexpectedValueException("Budget {$budget->id} has no period to start from.");
            $openingPeriod = $budget->periods()->last(fn (Period $period): bool => $period->getStartDate()->lessThan($startOfMonth)) ?? $firstPeriod;
            $closingPeriod = $budget->periods()->last(fn (Period $period): bool => $period->getStartDate()->lessThan($startOfNextMonth)) ?? $firstPeriod;

            if ($budget->hasRunningBalance()) {
                $this->parseRunningBalance($budgetMutation, $openingPeriod, $closingPeriod, $startOfMonth, $startOfNextMonth);
                $budgetMutations->push($budgetMutation);

                continue;
            }

            if ($openingPeriod->getEndDate()->greaterThanOrEqualTo($startOfMonth)) {
                $budgetMutation->startBalance = $openingPeriod->travelTo($startOfMonth)->getRemainingCredit();
                $this->parsePeriod($budgetMutation, $budget, $openingPeriod, $startOfMonth, $startOfNextMonth);
            }

            if ($openingPeriod->getId() !== $closingPeriod->getId()) {
                $budgetMutation->renewedCredit = BigDecimal::of($closingPeriod->getTotalPrice())->toScale(2);
                $this->parsePeriod($budgetMutation, $budget, $closingPeriod, $startOfMonth, $startOfNextMonth);
            }

            $budgetMutations->push($budgetMutation);
        }

        return $budgetMutations;
    }

    private function parseRunningBalance(BudgetMutation $budgetMutation, Period $openingPeriod, Period $closingPeriod, Carbon $startOfMonth, Carbon $startOfNextMonth): void
    {
        $startBalance = $openingPeriod->travelTo($startOfMonth)->getBalanceCredit();
        $endBalance = $closingPeriod->travelTo($startOfNextMonth)->getBalanceCredit();

        if ($openingPeriod->getId() !== $closingPeriod->getId()) {
            $renewalDate = $closingPeriod->getStartDate();
            $budgetMutation->renewedCredit = $closingPeriod->travelTo($renewalDate)->getBalanceCredit()
                ->minus($openingPeriod->travelTo($renewalDate)->getBalanceCredit());
        }

        $usedAmount = $startBalance->plus($budgetMutation->renewedCredit)->minus($endBalance);

        $budgetMutation->startBalance = $startBalance->isNegative() ? BigDecimal::of(0) : $startBalance;
        $budgetMutation->endBalance = $endBalance->isNegative() ? BigDecimal::of(0) : $endBalance;
        $budgetMutation->usedCredit = $budgetMutation->startBalance
            ->plus($budgetMutation->renewedCredit)
            ->minus($budgetMutation->endBalance);
        $budgetMutation->usedOutOfBudget = $usedAmount->minus($budgetMutation->usedCredit);
    }

    private function parsePeriod(BudgetMutation $budgetMutation, Budget $budget, Period $period, Carbon $startOfMonth, Carbon $startOfNextMonth): void
    {
        $periodAtStartOfMonth = $period->travelTo($startOfMonth);
        $periodAtEndOfMonth = $period->travelTo($startOfNextMonth);

        $startBalance = $periodAtStartOfMonth->getRemainingCredit(true);
        $endBalance = $periodAtEndOfMonth->getRemainingCredit(true);
        $usedAmount = $startBalance->minus($endBalance);

        if ($startBalance->isGreaterThanOrEqualTo(0) && $endBalance->isGreaterThanOrEqualTo(0)) {
            $budgetMutation->usedCredit = $budgetMutation->usedCredit->plus($usedAmount);
        } elseif ($startBalance->isLessThanOrEqualTo(0) && $endBalance->isLessThanOrEqualTo(0)) {
            $budgetMutation->usedOutOfBudget = $budgetMutation->usedOutOfBudget->plus($usedAmount);
        } else {
            // a part is in budget and a part is out of budget
            /** @var BigDecimal $balanceTop */
            $balanceTop = max($startBalance, $endBalance);
            /** @var BigDecimal $balanceLow */
            $balanceLow = min($startBalance, $endBalance);

            $budgetMutation->usedCredit = $budgetMutation->usedCredit->plus($balanceTop);
            $budgetMutation->usedOutOfBudget = $budgetMutation->usedOutOfBudget->plus($balanceLow->abs());

            if ($usedAmount->isLessThan(0)) {
                $budgetMutation->usedCredit = $budgetMutation->usedCredit->multipliedBy(-1);
                $budgetMutation->usedOutOfBudget = $budgetMutation->usedOutOfBudget->multipliedBy(-1);
            }
        }

        // if the period->endDate is within this month, we might have expired credit.
        if ($periodAtEndOfMonth->getEndDate()->lessThanOrEqualTo($startOfNextMonth)
            || $budget->archived_at?->lessThanOrEqualTo($startOfNextMonth)
            || $budget->ended_at->lessThanOrEqualTo($startOfNextMonth)
        ) {
            $budgetMutation->expiredCredit = $budgetMutation->expiredCredit->plus($periodAtEndOfMonth->getRemainingCredit());
            $budgetMutation->endBalance = BigDecimal::of(0);
        } else {
            // the period ends later, so register the endBalance at the end of the month
            $budgetMutation->endBalance = $periodAtEndOfMonth->getRemainingCredit();
        }
    }
}
