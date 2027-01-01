<?php

declare(strict_types=1);

use App\Models\Budget;
use App\Models\EmploymentHours;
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

it('adds up the planned hours of a budget per month', function () {
    // Given a budget from February until July
    $budget = Budget::factory()->create(['renewal_frequency' => 'monthly', 'started_at' => '2027-01-31 23:00:00', 'ended_at' => '2027-07-30 22:00:00']);

    // And an employee who is free on Wednesday and works four hours on Friday, planned from yesterday until Friday and one day in April
    $user = User::factory()->has(EmploymentHours::factory()->state(['minutes_per_weekday' => [480, 480, 0, 480, 240, 0, 0]]))->create();
    Plan::factory()->create(['user_id' => $user->id, 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id, 'starts_on' => '2027-03-08', 'ends_on' => '2027-03-14', 'minutes_per_day' => 480]);
    Plan::factory()->create(['user_id' => $user->id, 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id, 'starts_on' => '2027-04-01', 'ends_on' => '2027-04-01', 'minutes_per_day' => 120]);

    // When
    $months = $this->getJson(route('budget-planning-months.index', ['filter' => ['year' => 2027]]))->assertOk()->json('data.*.attributes');

    // Then planned hours count from tomorrow and only on working days
    expect($months)->toBe([
        ['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 2, 'plannedMinutes' => 0, 'lastPlannedDate' => null],
        ['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 3, 'plannedMinutes' => 720, 'lastPlannedDate' => '2027-03-12'],
        ['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 4, 'plannedMinutes' => 120, 'lastPlannedDate' => '2027-04-01'],
        ['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 5, 'plannedMinutes' => 0, 'lastPlannedDate' => null],
        ['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 6, 'plannedMinutes' => 0, 'lastPlannedDate' => null],
        ['budgetId' => (string) $budget->id, 'year' => 2027, 'month' => 7, 'plannedMinutes' => 0, 'lastPlannedDate' => null],
    ]);
});
