<?php

declare(strict_types=1);

use App\Models\BudgetType;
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
