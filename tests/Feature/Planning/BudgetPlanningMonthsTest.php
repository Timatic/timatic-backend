<?php

declare(strict_types=1);

use App\Models\Budget;
use App\Models\BudgetType;
use App\Models\BudgetVersion;
use App\Models\EmploymentHours;
use App\Models\Entry;
use App\Models\Plan;
use App\Models\User;
use Carbon\Carbon;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

beforeEach(function () {
    config(['timatic.feature.capacity_planning' => true]);
    Carbon::setTestNow('2027-03-09 10:00:00');
    $this->loginUser(permissions: ['plans.read']);
});

it('compares booked and planned hours per month with the hours of a monthly budget', function () {
    // Given a budget of 40 hours a month, raised to 50 hours from April
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['title' => 'Support', 'initial_minutes' => 2400, 'effective_from' => '2026-11-30 23:00:00', 'effective_to' => '2027-03-31 21:59:59']))
        ->has(BudgetVersion::factory()->state(['title' => 'Support plus', 'initial_minutes' => 3000, 'effective_from' => '2027-03-31 22:00:00', 'effective_to' => null]))
        ->create(['budget_type_id' => 'support', 'renewal_frequency' => 'monthly', 'started_at' => '2026-11-30 23:00:00', 'ended_at' => '2027-12-30 23:00:00']);

    Entry::factory()->create(['budget_id' => $budget->id, 'started_at' => '2026-12-10 09:00:00', 'ended_at' => '2026-12-11 04:00:00', 'minutes_spent' => 2700, 'is_internal' => false]);
    Entry::factory()->create(['budget_id' => $budget->id, 'started_at' => '2027-01-31 23:30:00', 'ended_at' => '2027-02-01 00:30:00', 'minutes_spent' => 60, 'is_internal' => false]);
    Entry::factory()->create(['budget_id' => $budget->id, 'started_at' => '2027-03-08 09:00:00', 'ended_at' => '2027-03-08 17:00:00', 'minutes_spent' => 480, 'is_internal' => false]);
    Entry::factory()->create(['budget_id' => $budget->id, 'started_at' => '2027-03-09 08:00:00', 'ended_at' => '2027-03-09 09:00:00', 'minutes_spent' => 60, 'is_internal' => false]);

    // And an employee who is free on Wednesday and works four hours on Friday, planned from yesterday until Friday and one day in April
    $user = User::factory()->has(EmploymentHours::factory()->state(['minutes_per_weekday' => [480, 480, 0, 480, 240, 0, 0]]))->create();
    Plan::factory()->create(['user_id' => $user->id, 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id, 'starts_on' => '2027-03-08', 'ends_on' => '2027-03-14', 'minutes_per_day' => 480]);
    Plan::factory()->create(['user_id' => $user->id, 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id, 'starts_on' => '2027-04-01', 'ends_on' => '2027-04-01', 'minutes_per_day' => 120]);

    // When
    $months = $this->getJson(route('budget-planning-months.index', ['filter' => ['year' => 2027]]))->assertOk()->json('data.*.attributes');

    // Then booked hours count until yesterday, planned hours from today and only on working days
    expect($months)->toHaveCount(12)
        ->and($months[0])->toBe(['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 1, 'startBalanceMinutes' => -300, 'initialMinutes' => 2400, 'bookedMinutes' => 0, 'plannedMinutes' => 0, 'lastPlannedDate' => null])
        ->and($months[1])->toBe(['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 2, 'startBalanceMinutes' => 2100, 'initialMinutes' => 2400, 'bookedMinutes' => 60, 'plannedMinutes' => 0, 'lastPlannedDate' => null])
        ->and($months[2])->toBe(['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 3, 'startBalanceMinutes' => 4440, 'initialMinutes' => 2400, 'bookedMinutes' => 480, 'plannedMinutes' => 1200, 'lastPlannedDate' => '2027-03-12'])
        ->and($months[3])->toBe(['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 4, 'startBalanceMinutes' => 5160, 'initialMinutes' => 3000, 'bookedMinutes' => 0, 'plannedMinutes' => 120, 'lastPlannedDate' => '2027-04-01']);
});

it('starts every month at zero when unused hours expire', function () {
    BudgetType::query()->whereKey('support')->update(['unused_hours_expire' => true]);

    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 2400, 'effective_from' => '2026-11-30 23:00:00']))
        ->create(['budget_type_id' => 'support', 'renewal_frequency' => 'monthly', 'started_at' => '2026-11-30 23:00:00', 'ended_at' => '2027-12-30 23:00:00']);
    Entry::factory()->create(['budget_id' => $budget->id, 'started_at' => '2027-03-08 09:00:00', 'ended_at' => '2027-03-08 17:00:00', 'minutes_spent' => 480, 'is_internal' => false]);

    $this->getJson(route('budget-planning-months.index', ['filter' => ['year' => 2027]]))
        ->assertOk()
        ->assertJsonPath('data.*.attributes.startBalanceMinutes', array_fill(0, 12, 0));
});

it('keeps one balance for a one-time budget, with a future settlement', function () {
    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 6000, 'effective_from' => '2026-11-30 23:00:00']))
        ->create(['budget_type_id' => 'support', 'renewal_frequency' => null, 'started_at' => '2026-11-30 23:00:00', 'ended_at' => '2027-04-29 22:00:00']);
    Entry::factory()->create(['budget_id' => $budget->id, 'started_at' => '2026-12-10 09:00:00', 'ended_at' => '2026-12-10 17:00:00', 'minutes_spent' => 480, 'is_internal' => false]);
    Entry::factory()->create(['budget_id' => $budget->id, 'entry_type' => 'custom', 'started_at' => '2027-03-31 22:00:00', 'ended_at' => '2027-03-31 20:00:00', 'minutes_spent' => -120, 'is_internal' => false]);

    $months = $this->getJson(route('budget-planning-months.index', ['filter' => ['year' => 2027]]))->assertOk()->json('data.*.attributes');

    expect($months)->toHaveCount(4)
        ->and($months[3])->toBe(['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 4, 'startBalanceMinutes' => 6000 - 480, 'initialMinutes' => 0, 'bookedMinutes' => -120, 'plannedMinutes' => 0, 'lastPlannedDate' => null]);
});

it('adds the hours of a yearly budget in the month it renews', function (bool $unusedHoursExpire, int $balanceInJanuary, int $balanceInJune) {
    BudgetType::query()->whereKey('support')->update(['unused_hours_expire' => $unusedHoursExpire]);

    $budget = Budget::factory()
        ->has(BudgetVersion::factory()->state(['initial_minutes' => 6000, 'effective_from' => '2025-05-31 22:00:00']))
        ->create(['budget_type_id' => 'support', 'renewal_frequency' => 'yearly', 'started_at' => '2025-05-31 22:00:00', 'ended_at' => '2029-05-31 22:00:00']);
    Entry::factory()->create(['budget_id' => $budget->id, 'started_at' => '2025-07-01 09:00:00', 'ended_at' => '2025-07-01 17:00:00', 'minutes_spent' => 6600, 'is_internal' => false]);
    Entry::factory()->create(['budget_id' => $budget->id, 'started_at' => '2026-07-01 09:00:00', 'ended_at' => '2026-07-01 17:00:00', 'minutes_spent' => 480, 'is_internal' => false]);

    $this->getJson(route('budget-planning-months.index', ['filter' => ['year' => 2027]]))
        ->assertOk()
        ->assertJsonPath('data.0.attributes.startBalanceMinutes', $balanceInJanuary)
        ->assertJsonPath('data.0.attributes.initialMinutes', 0)
        ->assertJsonPath('data.5.attributes.startBalanceMinutes', $balanceInJune)
        ->assertJsonPath('data.5.attributes.initialMinutes', 6000);
})->with([
    'unused hours stay' => [false, 2 * 6000 - 6600 - 480, 2 * 6000 - 6600 - 480],
    'unused hours expire' => [true, 6000 - 480, 0],
]);
