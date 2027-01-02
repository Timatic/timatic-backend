<?php

declare(strict_types=1);

use App\Models\EmploymentHours;
use App\Models\User;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

beforeEach(fn () => config(['timatic.feature.capacity_planning' => true]));

it('keeps the earlier standard week when the employment hours change', function () {
    $this->loginUser(permissions: ['users.update']);
    $user = User::factory()->create();
    EmploymentHours::factory()->create(['user_id' => $user->id, 'effective_from' => '2026-01-01', 'minutes_per_weekday' => [480, 480, 480, 480, 480, 0, 0]]);

    $this->postJson(route('employment-hours.store'), ['data' => ['type' => 'employmentHours', 'attributes' => [
        'userId' => (string) $user->id,
        'effectiveFrom' => '2027-03-10',
        'minutesPerWeekday' => [480, 480, 0, 480, 240, 0, 0],
    ]]])->assertCreated();

    $this->getJson(route('employment-hours.index', ['filter' => ['userId' => $user->id]]))
        ->assertOk()
        ->assertJsonPath('data.0.attributes.effectiveFrom', '2027-03-10')
        ->assertJsonPath('data.0.attributes.minutesPerWeekday', [480, 480, 0, 480, 240, 0, 0])
        ->assertJsonPath('data.1.attributes.effectiveFrom', '2026-01-01');
});

it('refuses a second standard week from the same date', function () {
    $this->loginUser(permissions: ['users.update']);
    $employmentHours = EmploymentHours::factory()->create(['effective_from' => '2027-01-01']);

    $data = ['data' => ['type' => 'employmentHours', 'attributes' => [
        'userId' => (string) $employmentHours->user_id,
        'effectiveFrom' => '2027-01-01',
        'minutesPerWeekday' => [480, 480, 480, 480, 0, 0, 0],
    ]]];

    $this->postJson(route('employment-hours.store'), $data)->assertJsonValidationErrorFor('data.attributes.effectiveFrom');
    $this->patchJson(route('employment-hours.update', $employmentHours), $data)->assertOk();
});

it('lets a planner read employment hours without changing them', function () {
    $this->loginUser(permissions: ['plans.read', 'plans.update']);
    $employmentHours = EmploymentHours::factory()->create();

    $this->getJson(route('employment-hours.index'))->assertOk();
    $this->deleteJson(route('employment-hours.destroy', $employmentHours))->assertForbidden();
});
