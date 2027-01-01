<?php

declare(strict_types=1);

use App\DataTransferObjects\BudgetMutation;
use App\Models\Budget;
use App\Models\BudgetVersion;
use App\Models\Entry;
use App\Services\BudgetUsageService;
use Brick\Math\BigDecimal;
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

it('values the hours in the balance at the new rate from the renewal on', function () {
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

it('keeps the balance of a budget that ends or is archived', function (array $closing, float $balance) {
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
        ->and($mutation->endBalance->toFloat())->toBe($balance);
})->with([
    'ended' => [['ended_at' => '2026-06-10'], 1000.0],
    'ended after a renewal' => [['ended_at' => '2026-06-20'], 2000.0],
    'archived' => [['archived_at' => '2026-06-10'], 1000.0],
]);

it('lets the balance of calendar months run on from month to month', function () {
    config(['timatic.feature.align_periods_to_month_start' => true]);
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'total_price' => 1000, 'effective_from' => '2026-03-31 22:00:00']))
        ->create([
            'budget_type_id' => 'support',
            'renewal_frequency' => 'monthly',
            'started_at' => '2026-03-31 22:00:00',
            'ended_at' => '2027-03-31 22:00:00',
        ]);
    Entry::factory()->for($budget)->create(['started_at' => '2026-04-10 10:00:00', 'minutes_spent' => 720]);

    $amounts = fn (string $month): array => array_map(
        fn ($amount): float => $amount->toFloat(),
        array_filter((array) resolve(BudgetUsageService::class)->get(Carbon::parse($month))->sole(), fn ($value): bool => $value instanceof BigDecimal),
    );

    expect($amounts('2026-04-01'))->toEqual([
        'startBalance' => 1000.0,
        'usedCredit' => 1200.0,
        'usedOutOfBudget' => 0.0,
        'expiredCredit' => 0.0,
        'renewedCredit' => 1000.0,
        'endBalance' => 800.0,
    ])->and($amounts('2026-05-01'))->toEqual([
        'startBalance' => 800.0,
        'usedCredit' => 0.0,
        'usedOutOfBudget' => 0.0,
        'expiredCredit' => 0.0,
        'renewedCredit' => 1000.0,
        'endBalance' => 1800.0,
    ]);
});
