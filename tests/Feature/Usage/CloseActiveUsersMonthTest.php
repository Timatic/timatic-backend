<?php

use App\Models\Entry;
use App\Models\MonthlyActiveUser;
use Carbon\Carbon;

it('stores who was active in the previous month', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 1, 0, 15, timezone: 'Europe/Amsterdam'));
    $entry = Entry::factory()->create([
        'started_at' => Carbon::create(2026, 11, 12, 9, timezone: 'Europe/Amsterdam')->utc(),
        'ended_at' => Carbon::create(2026, 11, 12, 10, timezone: 'Europe/Amsterdam')->utc(),
    ]);

    $this->artisan('active-users:close-month')->assertSuccessful();

    expect(MonthlyActiveUser::query()->where('period', '2026-11')->pluck('user_id')->all())->toBe([$entry->user_id]);
});

it('closes a given month', function () {
    Entry::factory()->create([
        'started_at' => Carbon::create(2026, 9, 12, 9, timezone: 'Europe/Amsterdam')->utc(),
        'ended_at' => Carbon::create(2026, 9, 12, 10, timezone: 'Europe/Amsterdam')->utc(),
    ]);

    $this->artisan('active-users:close-month', ['period' => '2026-09'])->assertSuccessful();

    expect(MonthlyActiveUser::query()->where('period', '2026-09')->count())->toBe(1);
});

it('leaves a month that is already closed as it is', function () {
    MonthlyActiveUser::factory()->create(['period' => '2026-09']);
    Entry::factory()->create([
        'started_at' => Carbon::create(2026, 9, 12, 9, timezone: 'Europe/Amsterdam')->utc(),
        'ended_at' => Carbon::create(2026, 9, 12, 10, timezone: 'Europe/Amsterdam')->utc(),
    ]);

    $this->artisan('active-users:close-month', ['period' => '2026-09'])->assertSuccessful();

    expect(MonthlyActiveUser::query()->where('period', '2026-09')->count())->toBe(1);
});
