<?php

declare(strict_types=1);

use App\Models\Budget;
use App\Models\BudgetType;
use App\Models\BudgetVersion;
use App\Models\Entry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

uses(RefreshDatabase::class);

it('keeps a running balance over the periods of a budget unless unused hours expire', function () {
    Carbon::setTestNow('2026-03-10 12:00:00');
    $this->loginUser(permissions: ['budgets.read']);

    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'effective_from' => '2026-01-01']))
        ->create([
            'budget_type_id' => 'support',
            'renewal_frequency' => 'monthly',
            'started_at' => '2025-12-31 23:00:00',
            'ended_at' => '2026-12-30 23:00:00',
        ]);
    Entry::factory()->for($budget)->create(['started_at' => '2025-12-20 10:00:00', 'minutes_spent' => 100, 'is_internal' => false]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-01-15 10:00:00', 'minutes_spent' => 400, 'is_internal' => false]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-02-15 10:00:00', 'minutes_spent' => 900, 'is_internal' => false]);

    $periods = $this->getJson("budgets/{$budget->id}/periods")->assertSuccessful()->collect('data')->take(3);

    expect($periods->pluck('attributes.balanceMinutes')->all())->toBe([100, -200, 400])
        ->and($periods->pluck('attributes.spentMinutes')->all())->toBe([500, 900, 0])
        ->and($periods->pluck('attributes.remainingMinutes')->all())->toBe([100, -300, 600]);

    BudgetType::query()->whereKey('support')->update(['unused_hours_expire' => true]);

    $periods = $this->getJson("budgets/{$budget->id}/periods")->assertSuccessful()->collect('data')->take(3);

    expect($periods->pluck('attributes.balanceMinutes')->all())->toBe([100, -300, 600])
        ->and($periods->pluck('attributes.remainingMinutes')->all())->toBe([100, -300, 600]);
});

it('gives the periods and their balance up to a later date', function () {
    Carbon::setTestNow('2026-03-10 12:00:00');
    $this->loginUser(permissions: ['budgets.read']);

    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'effective_from' => '2025-12-31 23:00:00', 'effective_to' => '2026-05-31 21:59:59']))
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 900, 'effective_from' => '2026-05-31 22:00:00', 'effective_to' => null]))
        ->create([
            'budget_type_id' => 'support',
            'renewal_frequency' => 'monthly',
            'started_at' => '2025-12-31 23:00:00',
            'ended_at' => '2027-12-30 23:00:00',
        ]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-05-15 10:00:00', 'minutes_spent' => 60, 'is_internal' => false]);

    $this->getJson("budgets/{$budget->id}/periods")
        ->assertSuccessful()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.3.attributes.spentMinutes', 60);

    $periods = $this->getJson("budgets/{$budget->id}/periods?until=2026-06-30")->assertSuccessful()->collect('data');

    expect($periods->pluck('attributes.initialMinutes')->all())->toBe([600, 600, 600, 600, 600, 900])
        ->and($periods->pluck('attributes.spentMinutes')->all())->toBe([0, 0, 0, 0, 60, 0])
        ->and($periods->pluck('attributes.balanceMinutes')->all())->toBe([600, 1200, 1800, 2400, 2940, 3840]);
});
