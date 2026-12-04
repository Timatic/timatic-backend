<?php

use App\Models\Budget;
use App\Models\Customer;
use App\Models\Integration;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Timatic\Jira\Models\ProjectMapping;
use Timatic\Jira\Requests\GetIssueRequest;
use Timatic\Jira\Requests\GetIssuesRequest;
use Timatic\Jira\TicketProvider;

afterEach(function () {
    MockClient::destroyGlobal();
});

it('fetches ticket details with comments and status changes as actions', function () {
    $customer = Customer::factory()->create();
    ProjectMapping::create(['integration_id' => Integration::factory()->create(['type' => 'jira'])->id, 'project_key' => 'ACME', 'project_name' => 'Acme', 'customer_id' => $customer->id, 'is_archived' => false]);
    MockClient::global([
        GetIssueRequest::class => MockResponse::make([
            'key' => 'ACME-12',
            'fields' => [
                'summary' => 'Login fails on Safari',
                'created' => '2026-09-01T10:00:00.000+0000',
                'resolutiondate' => '2026-09-05T16:00:00.000+0000',
                'issuetype' => ['name' => 'Bug'],
                'comment' => ['comments' => [
                    ['id' => '100', 'author' => ['displayName' => 'Ann', 'emailAddress' => 'ann@example.com'], 'body' => ['type' => 'doc'], 'created' => '2026-09-03T09:00:00.000+0000'],
                    ['id' => '101', 'author' => ['displayName' => 'Bob'], 'body' => ['type' => 'doc'], 'created' => '2026-09-04T09:00:00.000+0000'],
                ]],
            ],
            'renderedFields' => ['comment' => ['comments' => [
                ['id' => '100', 'body' => '<p>Reproduced it</p>'],
                ['id' => '101', 'body' => '<p> </p>'],
            ]]],
            'changelog' => ['histories' => [
                ['id' => '500', 'author' => ['displayName' => 'Bob', 'emailAddress' => 'bob@example.com'], 'created' => '2026-09-02T09:00:00.000+0000', 'items' => [
                    ['field' => 'assignee', 'fromString' => null, 'toString' => 'Bob'],
                    ['field' => 'status', 'fromString' => 'To Do', 'toString' => 'In Progress'],
                ]],
            ]],
        ]),
    ]);

    $ticket = TicketProvider::fromConfig(['cloud_id' => 'cloud-1', 'access_token' => 'token', 'cloud_url' => 'https://acme.atlassian.net'])
        ->fetchTicketDetails('acme-12');

    expect($ticket->type)->toBe('Bug')
        ->and($ticket->number)->toBe('ACME-12')
        ->and($ticket->title)->toBe('Login fails on Safari')
        ->and($ticket->created_at->toIso8601String())->toBe('2026-09-01T10:00:00+00:00')
        ->and($ticket->closed_at?->toIso8601String())->toBe('2026-09-05T16:00:00+00:00')
        ->and($ticket->url)->toBe('https://acme.atlassian.net/browse/ACME-12')
        ->and($ticket->customer_id)->toBe($customer->id)
        ->and($ticket->actions->map(fn ($action) => [$action->id, $action->text, $action->personDisplayName, $action->personEmail])->all())->toBe([
            ['changelog-500-1', "Status changed from 'To Do' to 'In Progress'", 'Bob', 'bob@example.com'],
            ['comment-100', 'Reproduced it', 'Ann', 'ann@example.com'],
        ]);
});

it('returns no ticket details when the issue does not exist', function () {
    MockClient::global([
        GetIssueRequest::class => MockResponse::make(['errorMessages' => ['Issue does not exist']], 404),
    ]);

    $ticket = TicketProvider::fromConfig(['cloud_id' => 'cloud-1', 'access_token' => 'token'])
        ->fetchTicketDetails('ACME-404');

    expect($ticket)->toBeNull();
});

it('finds no tickets when jira no longer accepts the api token', function () {
    // Given
    MockClient::global([
        GetIssuesRequest::class => MockResponse::make(['code' => 401, 'message' => 'Unauthorized'], 401),
        GetIssueRequest::class => MockResponse::make(['code' => 401, 'message' => 'Unauthorized'], 401),
    ]);
    $provider = TicketProvider::fromConfig(['cloud_id' => 'cloud-1', 'email' => 'jane@acme.test', 'api_token' => 'expired-token']);

    // When
    $tickets = $provider->searchTickets(null, 'login');
    $ticket = $provider->fetchTicketDetails('ACME-12');

    // Then
    expect($tickets)->toBeEmpty()
        ->and($ticket)->toBeNull();
});

it('searches only the projects mapped to the chosen customer', function () {
    // Given
    $integration = Integration::factory()->create(['type' => 'jira', 'config' => ['cloud_id' => 'cloud-1', 'access_token' => 'token']]);
    $customer = Customer::factory()->create();
    ProjectMapping::create(['integration_id' => $integration->id, 'project_key' => 'ACME', 'project_name' => 'Acme', 'customer_id' => $customer->id, 'is_archived' => false]);
    ProjectMapping::create(['integration_id' => $integration->id, 'project_key' => 'SHOP', 'project_name' => 'Shop', 'customer_id' => $customer->id, 'is_archived' => false]);
    $mockClient = MockClient::global([GetIssuesRequest::class => MockResponse::make(['issues' => []])]);

    // When
    TicketProvider::fromConfig([...$integration->config, 'integration_id' => $integration->id])->searchTickets($customer, 'process');

    // Then
    $mockClient->assertSent(fn (GetIssuesRequest $request) => $request->query()->get('jql') === 'text ~ "process*" AND project in ("ACME", "SHOP")');
});

it('finds no tickets for a customer without a mapped project', function () {
    // Given
    $integration = Integration::factory()->create(['type' => 'jira', 'config' => ['cloud_id' => 'cloud-1', 'access_token' => 'token']]);
    $mockClient = MockClient::global([GetIssuesRequest::class => MockResponse::make(['issues' => []])]);

    // When
    $tickets = TicketProvider::fromConfig([...$integration->config, 'integration_id' => $integration->id])
        ->searchTickets(Customer::factory()->create(), 'process');

    // Then
    expect($tickets)->toBeEmpty();
    $mockClient->assertNothingSent();
});

it('searches a ticket number with a long project key as an exact key', function () {
    // Given
    $integration = Integration::factory()->create(['type' => 'jira', 'config' => ['cloud_id' => 'cloud-1', 'access_token' => 'token']]);
    ProjectMapping::create(['integration_id' => $integration->id, 'project_key' => 'SILO', 'project_name' => 'Silo', 'is_archived' => true]);
    $mockClient = MockClient::global([GetIssuesRequest::class => MockResponse::make(['issues' => []])]);

    // When
    TicketProvider::fromConfig([...$integration->config, 'integration_id' => $integration->id])->searchTickets(null, 'SILO-9195');

    // Then
    $mockClient->assertSent(fn (GetIssuesRequest $request) => $request->query()->get('jql') === 'key = "SILO-9195"');
});

it('leaves archived projects out of a text search', function () {
    // Given
    $integration = Integration::factory()->create(['type' => 'jira', 'config' => ['cloud_id' => 'cloud-1', 'access_token' => 'token']]);
    ProjectMapping::create(['integration_id' => $integration->id, 'project_key' => 'ACME', 'project_name' => 'Acme', 'is_archived' => false]);
    ProjectMapping::create(['integration_id' => $integration->id, 'project_key' => 'OLD', 'project_name' => 'Old', 'is_archived' => true]);
    $mockClient = MockClient::global([GetIssuesRequest::class => MockResponse::make(['issues' => []])]);

    // When
    TicketProvider::fromConfig([...$integration->config, 'integration_id' => $integration->id])->searchTickets(null, 'process');

    // Then
    $mockClient->assertSent(fn (GetIssuesRequest $request) => $request->query()->get('jql') === 'text ~ "process*" AND project not in ("OLD")');
});

it('leaves projects mirrored by Backbone out of a search on an exact ticket number', function () {
    // Given
    $integration = Integration::factory()->create(['type' => 'jira', 'config' => ['cloud_id' => 'cloud-1', 'access_token' => 'token', 'backbone_project_keys' => ['VIS']]]);
    $mockClient = MockClient::global([GetIssuesRequest::class => MockResponse::make(['issues' => []])]);

    // When
    TicketProvider::fromConfig([...$integration->config, 'integration_id' => $integration->id])->searchTickets(null, 'VIS-840');

    // Then
    $mockClient->assertSent(fn (GetIssuesRequest $request) => $request->query()->get('jql') === 'key = "VIS-840" AND project not in ("VIS")');
});

it('finds an exact ticket number of the customer in an archived project', function () {
    // Given
    $integration = Integration::factory()->create(['type' => 'jira', 'config' => ['cloud_id' => 'cloud-1', 'access_token' => 'token']]);
    $customer = Customer::factory()->create();
    ProjectMapping::create(['integration_id' => $integration->id, 'project_key' => 'ACME', 'project_name' => 'Acme', 'customer_id' => $customer->id, 'is_archived' => false]);
    ProjectMapping::create(['integration_id' => $integration->id, 'project_key' => 'OLD', 'project_name' => 'Old', 'customer_id' => $customer->id, 'is_archived' => true]);
    $mockClient = MockClient::global([GetIssuesRequest::class => MockResponse::make(['issues' => []])]);

    // When
    TicketProvider::fromConfig([...$integration->config, 'integration_id' => $integration->id])->searchTickets($customer, 'OLD-12');

    // Then
    $mockClient->assertSent(fn (GetIssuesRequest $request) => $request->query()->get('jql') === 'key = "OLD-12" AND project in ("ACME", "OLD")');
});

it('lists tickets with the customer and budget of their project mapping', function () {
    // Given
    $integration = Integration::factory()->create(['type' => 'jira', 'config' => ['cloud_id' => 'cloud-1', 'access_token' => 'token']]);
    $budget = Budget::factory()->create();
    ProjectMapping::create(['integration_id' => $integration->id, 'project_key' => 'ACME', 'project_name' => 'Acme', 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id, 'is_archived' => false]);
    MockClient::global([GetIssuesRequest::class => MockResponse::make(['issues' => [
        ['key' => 'ACME-12', 'fields' => ['summary' => 'Login fails on Safari', 'created' => '2026-09-01T10:00:00.000+0000', 'issuetype' => ['name' => 'Bug']]],
    ]])]);

    // When
    $tickets = TicketProvider::fromConfig([...$integration->config, 'integration_id' => $integration->id])->searchTickets(null, 'login');

    // Then
    expect($tickets->map(fn ($ticket) => [$ticket->number, $ticket->customer_id, $ticket->budget_id])->all())
        ->toBe([['ACME-12', $budget->customer_id, $budget->id]]);
});

it('lists a ticket of an archived project with the customer and budget of its mapping', function () {
    // Given
    $integration = Integration::factory()->create(['type' => 'jira', 'config' => ['cloud_id' => 'cloud-1', 'access_token' => 'token']]);
    $budget = Budget::factory()->create();
    ProjectMapping::create(['integration_id' => $integration->id, 'project_key' => 'OLD', 'project_name' => 'Old', 'customer_id' => $budget->customer_id, 'budget_id' => $budget->id, 'is_archived' => true]);
    MockClient::global([GetIssuesRequest::class => MockResponse::make(['issues' => [
        ['key' => 'OLD-7', 'fields' => ['summary' => 'Migrate the old shop', 'created' => '2026-09-01T10:00:00.000+0000', 'issuetype' => ['name' => 'Task']]],
    ]])]);

    // When
    $tickets = TicketProvider::fromConfig([...$integration->config, 'integration_id' => $integration->id])->searchTickets(null, 'OLD-7');

    // Then
    expect($tickets->map(fn ($ticket) => [$ticket->number, $ticket->customer_id, $ticket->budget_id])->all())
        ->toBe([['OLD-7', $budget->customer_id, $budget->id]]);
});
