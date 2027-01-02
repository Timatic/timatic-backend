<?php

declare(strict_types=1);

use App\Models\Budget;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\User;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

beforeEach(fn () => config(['timatic.feature.capacity_planning' => true]));

it('has no planning endpoints while the feature is off', function (string $route) {
    config(['timatic.feature.capacity_planning' => false]);
    $this->loginUser(permissions: ['plans.read', 'users.update']);

    $this->getJson(route($route, ['filter' => ['year' => 2027]]))->assertNotFound();
})->with(['plans.index', 'employment-hours.index', 'budget-planning-months.index']);

it('lists the plans that overlap a date range', function () {
    $this->loginUser(permissions: ['plans.read']);

    Plan::factory()->create(['starts_on' => '2027-02-01', 'ends_on' => '2027-03-07']);
    $plan = Plan::factory()->create(['starts_on' => '2027-02-01', 'ends_on' => '2027-03-08']);
    Plan::factory()->create(['starts_on' => '2027-04-05', 'ends_on' => '2027-04-09']);

    $response = $this->getJson(route('plans.index', ['filter' => [
        'startsOn' => ['lte' => '2027-04-04'],
        'endsOn' => ['gte' => '2027-03-08'],
    ]]))->assertOk();

    expect($response->json('data.*.id'))->toBe([(string) $plan->id]);
});

it('stores, moves and deletes a plan', function () {
    $this->loginUser(permissions: ['plans.update']);
    $user = User::factory()->create();
    $budget = Budget::factory()->create();

    $attributes = [
        'userId' => (string) $user->id,
        'customerId' => (string) $budget->customer_id,
        'budgetId' => (string) $budget->id,
        'startsOn' => '2027-03-08',
        'endsOn' => '2027-03-12',
        'minutesPerDay' => 240,
    ];

    $id = $this->postJson(route('plans.store'), ['data' => ['type' => 'plans', 'attributes' => $attributes]])
        ->assertCreated()
        ->assertJsonPath('data.attributes.budgetId', (string) $budget->id)
        ->assertJsonPath('data.attributes.startsOn', '2027-03-08')
        ->json('data.id');

    $this->patchJson(route('plans.update', $id), ['data' => ['type' => 'plans', 'attributes' => [...$attributes, 'startsOn' => '2027-03-15', 'endsOn' => '2027-03-19']]])
        ->assertOk()
        ->assertJsonPath('data.attributes.endsOn', '2027-03-19');

    $this->deleteJson(route('plans.destroy', $id))->assertNoContent();

    expect(Plan::query()->count())->toBe(0);
});

it('requires a budget, except for the own organization', function () {
    $this->loginUser(permissions: ['plans.update']);
    $customer = Customer::factory()->create();

    $attributes = [
        'userId' => (string) User::factory()->create()->id,
        'customerId' => (string) $customer->id,
        'budgetId' => null,
        'startsOn' => '2027-03-08',
        'endsOn' => '2027-03-12',
        'minutesPerDay' => 480,
        'description' => 'Support',
    ];

    $this->postJson(route('plans.store'), ['data' => ['type' => 'plans', 'attributes' => $attributes]])
        ->assertJsonValidationErrorFor('data.attributes.budgetId');

    $customer->update(['is_own_organization' => true]);

    $this->postJson(route('plans.store'), ['data' => ['type' => 'plans', 'attributes' => $attributes]])
        ->assertCreated()
        ->assertJsonPath('data.attributes.budgetId', null)
        ->assertJsonPath('data.attributes.description', 'Support');
});

it('refuses a budget of another customer', function () {
    $this->loginUser(permissions: ['plans.update']);

    $this->postJson(route('plans.store'), ['data' => ['type' => 'plans', 'attributes' => [
        'userId' => (string) User::factory()->create()->id,
        'customerId' => (string) Customer::factory()->create()->id,
        'budgetId' => (string) Budget::factory()->create()->id,
        'startsOn' => '2027-03-08',
        'endsOn' => '2027-03-12',
        'minutesPerDay' => 480,
    ]]])->assertJsonValidationErrorFor('data.attributes.budgetId');
});

it('refuses changes by someone who can only view the planning', function () {
    $this->loginUser(permissions: ['plans.read']);

    $this->deleteJson(route('plans.destroy', Plan::factory()->create()))->assertForbidden();
    $this->getJson(route('plans.index'))->assertOk();
});
