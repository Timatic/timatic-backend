<?php

namespace App\Services;

use App\DataTransferObjects\ActiveUser;
use App\DataTransferObjects\ActiveUserTotal;
use App\Models\MonthlyActiveUser;
use App\Queries\ActiveUsersPerMonth;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Who was active per month: a closed month reads its stored snapshot, an open month is counted live.
 */
class ActiveUsersService
{
    /**
     * @return Collection<int, ActiveUser>
     */
    public function forPeriod(string $period): Collection
    {
        $closed = MonthlyActiveUser::query()
            ->where('period', $period)
            ->orderBy('first_activity_at')
            ->get();

        if ($closed->isNotEmpty()) {
            return $closed->map(fn (MonthlyActiveUser $activeUser) => new ActiveUser(
                period: $period,
                userId: $activeUser->user_id,
                firstActivityAt: $activeUser->first_activity_at,
                isClosed: true,
            ))->values();
        }

        return ActiveUsersPerMonth::forPeriod($period)->map(fn (object $activeUser) => new ActiveUser(
            period: $period,
            userId: (int) $activeUser->user_id,
            firstActivityAt: CarbonImmutable::parse($activeUser->first_activity_at, 'UTC'),
            isClosed: false,
        ))->values();
    }

    /**
     * @return Collection<int, ActiveUserTotal>
     */
    public function totals(string $fromPeriod, string $toPeriod): Collection
    {
        $closedCounts = MonthlyActiveUser::query()
            ->whereBetween('period', [$fromPeriod, $toPeriod])
            ->selectRaw('period, COUNT(*) AS active_users')
            ->groupBy('period')
            ->pluck('active_users', 'period');

        $months = CarbonPeriod::create(
            ActiveUsersPerMonth::firstDay($fromPeriod),
            '1 month',
            ActiveUsersPerMonth::firstDay($toPeriod),
        );

        return collect($months->toArray())->map(function (CarbonInterface $month) use ($closedCounts) {
            $period = $month->format('Y-m');

            if ($closedCounts->has($period)) {
                return new ActiveUserTotal($period, (int) $closedCounts->get($period), isClosed: true);
            }

            return new ActiveUserTotal($period, ActiveUsersPerMonth::forPeriod($period)->count(), isClosed: false);
        })->values();
    }
}
