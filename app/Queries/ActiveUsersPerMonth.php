<?php

namespace App\Queries;

use App\Models\Entry;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A user is active in a month when at least one of their entries or events starts in it.
 * Months follow the preferred timezone, so an entry at 00:30 on the 1st counts for that month.
 */
class ActiveUsersPerMonth
{
    /**
     * @return Collection<int, object{user_id: int, first_activity_at: string}>
     */
    public static function forPeriod(string $period): Collection
    {
        [$start, $end] = self::bounds($period);

        $entries = Entry::query()
            ->toBase()
            ->selectRaw('user_id, MIN(started_at) AS first_activity_at')
            ->whereNotNull('user_id')
            ->whereNull('deleted_at')
            ->whereBetween('started_at', [$start, $end])
            ->groupBy('user_id');

        // Not every source sends a start, so an event without one counts at its end
        $events = Event::query()
            ->toBase()
            ->selectRaw('user_id, MIN(COALESCE(started_at, ended_at)) AS first_activity_at')
            ->whereNotNull('user_id')
            ->whereRaw('COALESCE(started_at, ended_at) BETWEEN ? AND ?', [$start, $end])
            ->groupBy('user_id');

        /** @var Collection<int, object{user_id: int, first_activity_at: string}> $activeUsers */
        $activeUsers = DB::query()
            ->fromSub($entries->unionAll($events), 'activity')
            ->selectRaw('user_id, MIN(first_activity_at) AS first_activity_at')
            ->groupBy('user_id')
            ->orderBy('first_activity_at')
            ->get();

        return $activeUsers;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function bounds(string $period): array
    {
        $start = self::firstDay($period);

        return [$start->utc(), $start->endOfMonth()->utc()];
    }

    /**
     * Midnight on the first day of the month, in the preferred timezone.
     */
    public static function firstDay(string $period): CarbonImmutable
    {
        $firstDay = CarbonImmutable::createFromFormat('!Y-m', $period, config()->string('timatic.preferred_timezone'));

        if (! $firstDay instanceof CarbonImmutable) {
            throw new InvalidArgumentException("Period [{$period}] is not in the Y-m format.");
        }

        return $firstDay;
    }
}
