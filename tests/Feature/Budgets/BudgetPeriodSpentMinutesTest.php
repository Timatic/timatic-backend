<?php

use App\Models\Budget;
use App\Models\BudgetVersion;
use App\Models\Entry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

it('takes entries before the budget start date and after budget end date into account', function () {
    Event::fake();

    $budgetStart = Carbon::today()->subMonth();
    $budgetEnd = Carbon::today()->addMonth();

    /** @var Budget $budget */
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->count(1)->state([
            'total_price' => 100,
            'initial_minutes' => 60,
            'effective_from' => $budgetStart,
            'effective_to' => $budgetEnd,
        ]))
        ->has(Entry::factory()->state([
            'started_at' => $budgetStart->clone()->subDay(),
            'minutes_spent' => 10,
        ]))
        ->has(Entry::factory()->state([
            'started_at' => Carbon::now(),
            'minutes_spent' => 10,
        ]))
        ->has(Entry::factory()->state([
            'started_at' => $budgetEnd->clone()->addDay(),
            'minutes_spent' => 10,
        ]))
        ->create([
            'renewal_frequency' => null,
            'started_at' => $budgetStart,
            'ended_at' => $budgetEnd,
        ]);

    $period = $budget->getPeriodAt(Carbon::now());

    expect($period->getSpentMinutes())->toEqual(30);
});

it('doesnt count minutes spent on deleted entries', function () {
    Event::fake();

    $budgetStart = Carbon::today()->subMonth();
    $budgetEnd = Carbon::today()->addMonth();

    /** @var Budget $budget */
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->count(1)->state([
            'total_price' => 100,
            'initial_minutes' => 60,
            'effective_from' => $budgetStart,
            'effective_to' => $budgetEnd,
        ]))
        ->has(Entry::factory()->state([
            'started_at' => $budgetStart->clone()->subDay(),
            'minutes_spent' => 10,
        ]))
        ->has(Entry::factory()->state([
            'started_at' => $budgetEnd->clone()->addDay(),
            'minutes_spent' => 10,
            'deleted_at' => Carbon::now(),
        ]))
        ->create([
            'renewal_frequency' => null,
            'started_at' => $budgetStart,
            'ended_at' => $budgetEnd,
        ]);

    $period = $budget->getPeriodAt(Carbon::now());

    expect($period->getSpentMinutes())->toEqual(10);
});

it('counts an entry at local midnight on the first in the month that starts', function (string $start, string $at, string $previous) {
    Event::fake();
    $this->travelTo(Carbon::parse('2026-08-20', 'UTC'));
    $from = Carbon::parse($start, 'Europe/Amsterdam')->utc();
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 600, 'effective_from' => $from, 'effective_to' => null]))
        ->has(Entry::factory()->state(['started_at' => Carbon::parse($at, 'Europe/Amsterdam')->utc(), 'minutes_spent' => 60, 'is_internal' => false]))
        ->create(['renewal_frequency' => 'monthly', 'started_at' => $from, 'ended_at' => $from->copy()->addYear(), 'archived_at' => null]);

    expect($budget->getPeriodAt(Carbon::parse($previous, 'UTC'))->getSpentMinutes())->toBe(0)
        ->and($budget->getPeriodAt(Carbon::parse($at, 'Europe/Amsterdam')->addDay())->getSpentMinutes())->toBe(60);
})->with([
    'winter' => ['2026-01-01', '2026-02-01', '2026-01-15'],
    'summer' => ['2026-01-01', '2026-07-01', '2026-06-15'],
]);
