<?php

declare(strict_types=1);

use App\DataTransferObjects\BudgetMutation;
use App\Models\Budget;
use App\Models\BudgetVersion;
use App\Models\Entry;
use App\Services\BudgetUsageService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    Event::fake();
    Budget::query()->delete();
    config(['timatic.feature.align_periods_to_month_start' => false]);
    Carbon::setTestNow('2026-06-20 12:00:00');
});

it('counts usage before and after a renewal once and pays an overrun from the renewed hours', function () {
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'total_price' => 1000, 'effective_from' => '2026-04-15']))
        ->create([
            'budget_type_id' => 'support',
            'renewal_frequency' => 'monthly',
            'started_at' => '2026-04-15',
            'ended_at' => '2027-04-15',
        ]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-05-20 10:00:00', 'minutes_spent' => 1320]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-06-05 10:00:00', 'minutes_spent' => 60]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-06-18 10:00:00', 'minutes_spent' => 120]);

    /** @var BudgetMutation $mutation */
    $mutation = resolve(BudgetUsageService::class)->get(Carbon::parse('2026-06-01'))->sole();

    expect($mutation->startBalance->toFloat())->toBe(0.0)
        ->and($mutation->renewedCredit->toFloat())->toBe(1000.0)
        ->and($mutation->expiredCredit->toFloat())->toBe(0.0)
        ->and($mutation->usedCredit->toFloat())->toBe(500.0)
        ->and($mutation->usedOutOfBudget->toFloat())->toBe(-200.0)
        ->and($mutation->endBalance->toFloat())->toBe(500.0);
});

it('values the carried hours at the new rate from the renewal on', function () {
    Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'total_price' => 1000, 'effective_from' => '2026-05-15', 'effective_to' => '2026-06-14 21:59:59']))
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'total_price' => 1250, 'effective_from' => '2026-06-14 22:00:00']))
        ->create([
            'budget_type_id' => 'support',
            'renewal_frequency' => 'monthly',
            'started_at' => '2026-05-15',
            'ended_at' => '2027-05-15',
        ]);

    /** @var BudgetMutation $mutation */
    $mutation = resolve(BudgetUsageService::class)->get(Carbon::parse('2026-06-01'))->sole();

    expect($mutation->startBalance->toFloat())->toBe(1000.0)
        ->and($mutation->renewedCredit->toFloat())->toBe(1500.0)
        ->and($mutation->usedCredit->toFloat())->toBe(0.0)
        ->and($mutation->endBalance->toFloat())->toBe(2500.0);
});

it('keeps the balance of a budget that ends or is archived', function (array $closing) {
    Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'total_price' => 1000, 'effective_from' => '2026-05-15']))
        ->create([
            'budget_type_id' => 'support',
            'renewal_frequency' => 'monthly',
            'started_at' => '2026-05-15',
            'ended_at' => '2027-05-15',
            ...$closing,
        ]);

    /** @var BudgetMutation $mutation */
    $mutation = resolve(BudgetUsageService::class)->get(Carbon::parse('2026-06-01'))->sole();

    expect($mutation->expiredCredit->toFloat())->toBe(0.0)
        ->and($mutation->endBalance->toFloat())->toBe(1000.0);
})->with([
    'ended' => [['ended_at' => '2026-06-10']],
    'archived' => [['archived_at' => '2026-06-10']],
]);
