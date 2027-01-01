<?php

declare(strict_types=1);

use App\Models\Budget;
use App\Models\BudgetVersion;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['timatic.feature.budget_portal' => true]);
});

it('creates a share link and stores only the hash of its token', function () {
    config(['app.frontend_url' => 'https://app.timatic.test/']);
    $this->loginUser(permissions: ['customers.update', 'customers.read']);
    $customer = Customer::factory()->create();

    $response = $this->postJson("customers/{$customer->id}/share-link")
        ->assertCreated()
        ->assertJsonPath('data.type', 'customer-share-links')
        ->assertJsonPath('data.id', (string) $customer->id);

    $token = Str::after($response->json('data.attributes.url'), '#');
    expect($token)->toHaveLength(48)
        ->and($response->json('data.attributes.url'))->toBe("https://app.timatic.test/budget-portal#{$token}")
        ->and($customer->refresh()->share_token_hash)->toBe(hash('sha256', $token));
    $this->getJson("customers/{$customer->id}")->assertJsonPath('data.attributes.isShared', true);
});

it('invalidates the previous token when a new share link is created', function () {
    $this->loginUser(permissions: ['customers.update']);
    $customer = Customer::factory()->create();
    $oldToken = Str::after($this->postJson("customers/{$customer->id}/share-link")->json('data.attributes.url'), '#');

    $newToken = Str::after($this->postJson("customers/{$customer->id}/share-link")->json('data.attributes.url'), '#');

    Auth::forgetGuards();
    $this->getJson('budgets', ['Authorization' => 'ShareToken '.$oldToken])->assertUnauthorized();
    $this->getJson('budgets', ['Authorization' => 'ShareToken '.$newToken])->assertSuccessful();
});

it('revokes a share link', function () {
    $this->loginUser(permissions: ['customers.update', 'customers.read']);
    $customer = Customer::factory()->create();
    $token = Str::after($this->postJson("customers/{$customer->id}/share-link")->json('data.attributes.url'), '#');

    $this->deleteJson("customers/{$customer->id}/share-link")->assertNoContent();

    expect($customer->refresh()->share_token_hash)->toBeNull();
    $this->getJson("customers/{$customer->id}")->assertJsonPath('data.attributes.isShared', false);
    Auth::forgetGuards();
    $this->getJson('budgets', ['Authorization' => 'ShareToken '.$token])->assertUnauthorized();
});

it('refuses existing and new share links while the budget portal is disabled, but still revokes them', function () {
    config(['timatic.feature.budget_portal' => false]);
    $customer = Customer::factory()->create(['share_token_hash' => hash('sha256', 'secret-token')]);
    $this->getJson('budgets', ['Authorization' => 'ShareToken secret-token'])->assertUnauthorized();
    Auth::forgetGuards();
    $this->loginUser(permissions: ['customers.update']);

    $this->postJson("customers/{$customer->id}/share-link")->assertNotFound();
    expect($customer->refresh()->share_token_hash)->toBe(hash('sha256', 'secret-token'));

    $this->deleteJson("customers/{$customer->id}/share-link")->assertNoContent();
    expect($customer->refresh()->share_token_hash)->toBeNull();
});

it('does not let a user who cannot update the customer create or revoke a share link', function () {
    $this->loginUser(permissions: ['customers.read']);
    $customer = Customer::factory()->create(['share_token_hash' => hash('sha256', 'secret-token')]);

    $this->postJson("customers/{$customer->id}/share-link")->assertForbidden();
    $this->deleteJson("customers/{$customer->id}/share-link")->assertForbidden();

    expect($customer->refresh()->share_token_hash)->toBe(hash('sha256', 'secret-token'));
});

it('lists only the active budgets shown to the customer, whatever the share token filters on', function () {
    $customer = Customer::factory()->create(['share_token_hash' => hash('sha256', 'secret-token')]);
    $visibleBudget = BudgetVersion::factory()->for(Budget::factory()->for($customer))->create(['total_price' => 1000])->budget;
    BudgetVersion::factory()->for(Budget::factory()->for($customer)->state(['show_to_customer' => false]))->create();
    BudgetVersion::factory()->for(Budget::factory()->for($customer)->state(['archived_at' => now()]))->create();
    $otherCustomersBudget = BudgetVersion::factory()->create()->budget;

    $response = $this->get(
        "budgets?include=customer,budgetType&filter[customerId]={$otherCustomersBudget->customer_id}&filter[showToCustomer]=false",
        ['Authorization' => 'ShareToken secret-token'],
    );

    $response->assertSuccessful();
    expect($response->json('data.*.id'))->toBe([(string) $visibleBudget->id])
        ->and($response->json('data.0.attributes'))->not->toHaveKeys(['totalPrice', 'contractId', 'changeId'])
        ->and(collect($response->json('included'))->pluck('type')->sort()->values()->all())->toBe(['budgetTypes', 'customers']);
});

it('reads a budget of its customer with a share token, without prices', function () {
    $customer = Customer::factory()->create([
        'name' => 'Acme',
        'color' => 'ff0000',
        'hourly_rate' => 95,
        'share_token_hash' => hash('sha256', 'secret-token'),
    ]);
    $budget = Budget::factory()->for($customer)->create([
        'budget_type_id' => 'project',
        'started_at' => '2026-01-10 00:00:00',
        'ended_at' => '2026-06-30 00:00:00',
        'renewal_frequency' => null,
    ]);
    BudgetVersion::factory()->for($budget)->create([
        'title' => 'Website',
        'description' => 'Maintenance',
        'initial_minutes' => 600,
        'total_price' => 1000,
        'contract_id' => 'contract-1',
        'change_id' => 'change-1',
        'effective_from' => '2026-01-10 00:00:00',
    ]);

    $response = $this->getJson("budgets/{$budget->id}?include=customer,budgetType", ['Authorization' => 'ShareToken secret-token']);

    $response->assertSuccessful()
        ->assertJsonPath('data.attributes', [
            'budgetTypeId' => 'project',
            'customerId' => (string) $customer->id,
            'showToCustomer' => true,
            'title' => 'Website',
            'description' => 'Maintenance',
            'startedAt' => '2026-01-10T00:00:00.000000Z',
            'endedAt' => '2026-06-30T00:00:00.000000Z',
            'initialMinutes' => 600,
            'isArchived' => false,
            'renewalFrequency' => null,
            'createdAt' => $budget->created_at->toJSON(),
            'updatedAt' => $budget->activeVersion()->updated_at->toJSON(),
        ]);
    $included = collect($response->json('included'));
    expect($included->firstWhere('type', 'customers')['attributes'])->toBe([
        'name' => 'Acme',
        'color' => 'ff0000',
        'isOwnOrganization' => false,
        'isShared' => true,
        'createdAt' => $customer->created_at->toJSON(),
        'updatedAt' => $customer->updated_at->toJSON(),
    ])
        ->and($included->firstWhere('type', 'budgetTypes')['attributes']['title'])->toBe('Project');
});

it('hides period prices from a share token while users keep seeing them', function () {
    $customer = Customer::factory()->create(['share_token_hash' => hash('sha256', 'secret-token')]);
    $budget = Budget::factory()->for($customer)->create([
        'started_at' => '2026-01-10 00:00:00',
        'ended_at' => '2026-06-30 00:00:00',
        'renewal_frequency' => null,
    ]);
    BudgetVersion::factory()->for($budget)->create([
        'title' => 'Website',
        'description' => 'Maintenance',
        'initial_minutes' => 600,
        'total_price' => 1000,
        'effective_from' => '2026-01-10 00:00:00',
    ]);
    $this->loginUser(permissions: ['budgets.read']);
    $this->getJson("budgets/{$budget->id}/periods")->assertJsonPath('data.0.attributes.totalPrice', '1000.00');
    Auth::forgetGuards();

    $response = $this->getJson("budgets/{$budget->id}/periods", ['Authorization' => 'ShareToken secret-token']);

    $response->assertSuccessful()
        ->assertJsonPath('data.0.attributes', [
            'budgetTitle' => 'Website',
            'budgetDescription' => 'Maintenance',
            'startDate' => '2026-01-10T00:00:00.000000Z',
            'endDate' => '2026-06-30T00:00:00.000000Z',
            'initialMinutes' => 600,
            'remainingMinutes' => 600,
            'spentMinutes' => 0,
            'ticketCount' => 0,
        ]);
});

it('reads the time spent totals of a budget of its customer with a share token', function () {
    $customer = Customer::factory()->create(['share_token_hash' => hash('sha256', 'secret-token')]);
    $budget = Budget::factory()->for($customer)->create(['renewal_frequency' => null]);
    BudgetVersion::factory()->for($budget)->create(['effective_from' => $budget->started_at]);

    $this->getJson("budget-time-spent-totals?filter[budgetId]={$budget->id}&periodUnit=month", ['Authorization' => 'ShareToken secret-token'])
        ->assertSuccessful()
        ->assertJsonPath('data.0.type', 'budget-time-spent-totals');
});

it('hides a budget from the share link while it is hidden from the customer, without revoking the link', function () {
    $this->loginUser(permissions: ['budgets.update']);
    $customer = Customer::factory()->create(['share_token_hash' => hash('sha256', 'secret-token')]);
    $budget = BudgetVersion::factory()->for(Budget::factory()->for($customer))->create()->budget;

    $this->patchJson("budgets/{$budget->id}", ['type' => 'budgets', 'attributes' => ['showToCustomer' => false]])->assertSuccessful();
    Auth::forgetGuards();
    $this->getJson("budgets/{$budget->id}", ['Authorization' => 'ShareToken secret-token'])->assertForbidden();

    $this->loginUser(permissions: ['budgets.update']);
    $this->patchJson("budgets/{$budget->id}", ['type' => 'budgets', 'attributes' => ['showToCustomer' => true]])->assertSuccessful();
    Auth::forgetGuards();
    $this->getJson("budgets/{$budget->id}", ['Authorization' => 'ShareToken secret-token'])->assertSuccessful();
});

it('denies a share token everything but reading the visible budgets of its customer', function (string $method, string $uri) {
    $customer = Customer::factory()->create(['share_token_hash' => hash('sha256', 'secret-token')]);
    $budget = BudgetVersion::factory()->for(Budget::factory()->for($customer))->create()->budget;
    $hiddenBudget = BudgetVersion::factory()->for(Budget::factory()->for($customer)->state(['show_to_customer' => false]))->create()->budget;
    $archivedBudget = BudgetVersion::factory()->for(Budget::factory()->for($customer)->state(['archived_at' => now()]))->create()->budget;
    $otherBudget = BudgetVersion::factory()->create()->budget;
    $uri = str_replace(
        ['{customer}', '{budget}', '{hiddenBudget}', '{archivedBudget}', '{otherBudget}'],
        [$customer->id, $budget->id, $hiddenBudget->id, $archivedBudget->id, $otherBudget->id],
        $uri,
    );

    $this->json($method, $uri, [], ['Authorization' => 'ShareToken secret-token'])->assertForbidden();
})->with([
    'a budget of another customer' => ['GET', 'budgets/{otherBudget}'],
    'a budget hidden from the customer' => ['GET', 'budgets/{hiddenBudget}'],
    'an archived budget' => ['GET', 'budgets/{archivedBudget}'],
    'a budget that does not exist' => ['GET', 'budgets/999999'],
    'the periods of another customer\'s budget' => ['GET', 'budgets/{otherBudget}/periods'],
    'the periods of a hidden budget' => ['GET', 'budgets/{hiddenBudget}/periods'],
    'the periods of an archived budget' => ['GET', 'budgets/{archivedBudget}/periods'],
    'the totals of another customer\'s budget' => ['GET', 'budget-time-spent-totals?filter[budgetId]={otherBudget}&periodUnit=month'],
    'the totals of a hidden budget' => ['GET', 'budget-time-spent-totals?filter[budgetId]={hiddenBudget}&periodUnit=month'],
    'the totals of an archived budget' => ['GET', 'budget-time-spent-totals?filter[budgetId]={archivedBudget}&periodUnit=month'],
    'the customer itself' => ['GET', 'customers/{customer}'],
    'entries' => ['GET', 'entries?filter[budgetId]={budget}'],
    'included entries' => ['GET', 'budgets/{budget}?include=entries'],
    'included users' => ['GET', 'budgets/{budget}?include=allowedUsers'],
    'included users on the list' => ['GET', 'budgets?include=allowedUsers'],
    'includes as an array' => ['GET', 'budgets/{budget}?include[]=customer'],
    'a budget filter as an array' => ['GET', 'budget-time-spent-totals?filter[budgetId][]={budget}&periodUnit=month'],
    'the entries export of a visible budget' => ['GET', 'budgets/{budget}/entries-export'],
    'updating a budget' => ['PATCH', 'budgets/{budget}'],
    'a new share link' => ['POST', 'customers/{customer}/share-link'],
]);

it('throttles a share token to 120 requests a minute', function () {
    $this->freezeTime();
    Customer::factory()->create(['share_token_hash' => hash('sha256', 'secret-token')]);
    foreach (range(1, 120) as $request) {
        $this->getJson('budgets', ['Authorization' => 'ShareToken secret-token'])->assertSuccessful();
    }

    $this->getJson('budgets', ['Authorization' => 'ShareToken secret-token'])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', 60);
});
