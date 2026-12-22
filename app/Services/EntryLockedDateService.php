<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;

class EntryLockedDateService
{
    public function __construct(private Authenticatable $user, private ClosedMonthDateService $closedMonthDateService) {}

    public function get(): CarbonImmutable
    {
        $today = CarbonImmutable::today(config('timatic.preferred_timezone'));

        $canMutateEntriesUntil = $today->subDays(config('timatic.entries_locked_after_days'));

        if ($this->user->can('entries.update_from_previous_month')) {
            $canMutateEntriesUntil = $canMutateEntriesUntil->min($today->startOfMonth()->subMonth());
        }

        if (config('timatic.months_are_closed')) {
            $canMutateEntriesUntil = $canMutateEntriesUntil->max($this->closedMonthDateService->get());
        }

        return $canMutateEntriesUntil->subSecond();
    }
}
