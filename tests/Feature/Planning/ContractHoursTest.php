<?php

declare(strict_types=1);

use App\Models\ContractHours;
use App\Models\User;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

beforeEach(fn () => config(['timatic.feature.capacity_planning' => true]));

it('keeps the earlier standard week when the contract changes', function () {
    $this->loginUser(permissions: ['users.update']);
    $user = User::factory()->create();
    ContractHours::factory()->create(['user_id' => $user->id, 'effective_from' => '2026-01-01', 'minutes_per_weekday' => [480, 480, 480, 480, 480, 0, 0]]);

    $this->postJson(route('contract-hours.store'), ['data' => ['type' => 'contractHours', 'attributes' => [
        'userId' => (string) $user->id,
        'effectiveFrom' => '2027-03-10',
        'minutesPerWeekday' => [480, 480, 0, 480, 240, 0, 0],
    ]]])->assertCreated();

    $this->getJson(route('contract-hours.index', ['filter' => ['userId' => $user->id]]))
        ->assertOk()
        ->assertJsonPath('data.0.attributes.effectiveFrom', '2027-03-10')
        ->assertJsonPath('data.0.attributes.minutesPerWeekday', [480, 480, 0, 480, 240, 0, 0])
        ->assertJsonPath('data.1.attributes.effectiveFrom', '2026-01-01');
});

it('refuses a second standard week from the same date', function () {
    $this->loginUser(permissions: ['users.update']);
    $contractHours = ContractHours::factory()->create(['effective_from' => '2027-01-01']);

    $data = ['data' => ['type' => 'contractHours', 'attributes' => [
        'userId' => (string) $contractHours->user_id,
        'effectiveFrom' => '2027-01-01',
        'minutesPerWeekday' => [480, 480, 480, 480, 0, 0, 0],
    ]]];

    $this->postJson(route('contract-hours.store'), $data)->assertJsonValidationErrorFor('data.attributes.effectiveFrom');
    $this->patchJson(route('contract-hours.update', $contractHours), $data)->assertOk();
});

it('lets a planner read contract hours without changing them', function () {
    $this->loginUser(permissions: ['plans.read', 'plans.update']);
    $contractHours = ContractHours::factory()->create();

    $this->getJson(route('contract-hours.index'))->assertOk();
    $this->deleteJson(route('contract-hours.destroy', $contractHours))->assertForbidden();
});
