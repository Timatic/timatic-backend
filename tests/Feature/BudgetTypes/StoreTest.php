<?php

declare(strict_types=1);

use App\Models\Budget;
use App\Models\BudgetType;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

uses(RefreshDatabase::class);

it('creates a budget type whose unused hours carry over by default', function () {
    $this->loginUser(permissions: ['budget-types.create']);

    $this->postJson('budget-types', [
        'type' => 'budgetTypes',
        'attributes' => ['title' => 'Prepaid card', 'renewalFrequencies' => ['monthly']],
    ])->assertCreated()
        ->assertJsonPath('data.id', 'prepaid_card')
        ->assertJsonPath('data.attributes.title', 'Prepaid card')
        ->assertJsonPath('data.attributes.renewalFrequencies', ['monthly'])
        ->assertJsonPath('data.attributes.unusedHoursExpire', false);
});

it('refuses a title that gives the id of an existing budget type', function () {
    $this->loginUser(permissions: ['budget-types.create']);
    BudgetType::factory()->create(['id' => 'prepaid_card']);

    $this->postJson('budget-types', [
        'type' => 'budgetTypes',
        'attributes' => ['title' => 'Prepaid Card', 'renewalFrequencies' => []],
    ])->assertUnprocessable();
});

it('updates a budget type and keeps its id', function () {
    $this->loginUser(permissions: ['budget-types.update']);
    BudgetType::factory()->create(['id' => 'prepaid_card', 'renewal_frequencies' => ['monthly'], 'has_supervisor' => true]);

    $this->patchJson('budget-types/prepaid_card', [
        'type' => 'budgetTypes',
        'attributes' => ['title' => 'Strippenkaart', 'unusedHoursExpire' => true],
    ])->assertSuccessful()
        ->assertJsonPath('data.id', 'prepaid_card')
        ->assertJsonPath('data.attributes.title', 'Strippenkaart')
        ->assertJsonPath('data.attributes.renewalFrequencies', ['monthly'])
        ->assertJsonPath('data.attributes.hasSupervisor', true)
        ->assertJsonPath('data.attributes.unusedHoursExpire', true);
});

it('forbids managing budget types without the permission', function () {
    $this->loginUser(permissions: ['budget-types.read']);
    BudgetType::factory()->create(['id' => 'prepaid_card']);

    $this->postJson('budget-types', ['type' => 'budgetTypes'])->assertForbidden();
    $this->patchJson('budget-types/prepaid_card', ['type' => 'budgetTypes'])->assertForbidden();
});

it('refuses to change the financial settings once a customer has a budget of the type', function (string $attribute, mixed $value) {
    $this->loginUser(permissions: ['budget-types.update']);
    $budgetType = BudgetType::factory()->create([
        'id' => 'prepaid_card',
        'renewal_frequencies' => ['monthly', 'yearly'],
        'has_total_price' => true,
    ]);
    Budget::factory()->for($budgetType)->create(['archived_at' => now()]);

    $this->patchJson('budget-types/prepaid_card', [
        'type' => 'budgetTypes',
        'attributes' => [$attribute => $value],
    ])->assertUnprocessable();
})->with([
    ['renewalFrequencies', ['monthly']],
    ['hasTotalPrice', false],
    ['unusedHoursExpire', true],
]);

it('still changes the other settings once a customer has a budget of the type', function () {
    $this->loginUser(permissions: ['budget-types.update']);
    $budgetType = BudgetType::factory()->create([
        'id' => 'prepaid_card',
        'renewal_frequencies' => ['monthly', 'yearly'],
        'has_total_price' => true,
    ]);
    Budget::factory()->for($budgetType)->create();

    $this->patchJson('budget-types/prepaid_card', [
        'type' => 'budgetTypes',
        'attributes' => [
            'title' => 'Strippenkaart',
            'isArchived' => true,
            'renewalFrequencies' => ['yearly', 'monthly'],
            'hasTotalPrice' => true,
            'unusedHoursExpire' => false,
        ],
    ])->assertSuccessful()
        ->assertJsonPath('data.attributes.title', 'Strippenkaart')
        ->assertJsonPath('data.attributes.isArchived', true)
        ->assertJsonPath('data.attributes.financialSettingsLocked', true);
});

it('still changes the financial settings when only the own organisation has budgets of the type', function () {
    $this->loginUser(permissions: ['budget-types.update']);
    $budgetType = BudgetType::factory()->create(['id' => 'leave_hours', 'renewal_frequencies' => ['monthly']]);
    Budget::factory()->for($budgetType)->for(Customer::factory()->create(['is_own_organization' => true]))->create();

    $this->patchJson('budget-types/leave_hours', [
        'type' => 'budgetTypes',
        'attributes' => ['unusedHoursExpire' => true],
    ])->assertSuccessful()
        ->assertJsonPath('data.attributes.unusedHoursExpire', true)
        ->assertJsonPath('data.attributes.financialSettingsLocked', false);
});

it('cannot delete a budget type', function () {
    $this->loginUser(permissions: ['budget-types.update']);
    BudgetType::factory()->create(['id' => 'prepaid_card']);

    $this->deleteJson('budget-types/prepaid_card')->assertMethodNotAllowed();
});
