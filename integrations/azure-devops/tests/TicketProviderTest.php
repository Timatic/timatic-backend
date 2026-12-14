<?php

use App\Integrations\Tickets\TicketService;
use App\Models\Budget;
use App\Models\Customer;
use App\Models\Integration;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\OAuth2\GetClientCredentialsTokenRequest;
use Timatic\AzureDevOps\Models\ProjectMapping;
use Timatic\AzureDevOps\Requests\GetWorkItemCommentsRequest;
use Timatic\AzureDevOps\Requests\GetWorkItemRequest;
use Timatic\AzureDevOps\Requests\GetWorkItemsRequest;
use Timatic\AzureDevOps\Requests\QueryWorkItemIdsRequest;

afterEach(fn () => MockClient::destroyGlobal());

it('searches the open work items of the projects linked to a customer', function () {
    config(['services.azure' => ['tenant' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => 'secret-1']]);
    $integration = Integration::create(['title' => 'Azure DevOps', 'type' => 'azure-devops', 'config' => ['organization' => 'contoso']]);
    $customer = Customer::factory()->create();
    $budget = Budget::factory()->create(['customer_id' => $customer->id]);
    ProjectMapping::create(['integration_id' => $integration->id, 'project_id' => 'p-1', 'project_name' => 'Webshop', 'customer_id' => $customer->id, 'budget_id' => $budget->id]);
    $mockClient = MockClient::global([
        GetClientCredentialsTokenRequest::class => MockResponse::make(['access_token' => 'token-1', 'expires_in' => 3600]),
        QueryWorkItemIdsRequest::class => MockResponse::make(['workItems' => [['id' => 42]]]),
        GetWorkItemsRequest::class => MockResponse::make(['value' => [[
            'id' => 42,
            'fields' => ['System.Title' => 'Checkout fails', 'System.WorkItemType' => 'Bug', 'System.TeamProject' => 'Webshop', 'System.CreatedDate' => '2026-12-01T09:00:00Z'],
        ]]]),
    ]);

    $tickets = app(TicketService::class)->searchTickets($customer, null, null);

    expect($tickets)->toHaveCount(1)
        ->and($tickets->first())->toMatchArray([
            'type' => 'Bug',
            'id' => 'AB#42',
            'number' => 'AB#42',
            'title' => 'Checkout fails',
            'url' => 'https://dev.azure.com/contoso/Webshop/_workitems/edit/42',
            'customer_id' => $customer->id,
            'budget_id' => $budget->id,
        ]);
    $mockClient->assertSent(fn ($request) => $request instanceof QueryWorkItemIdsRequest
        && str_contains($request->body()->all()['query'], "[System.TeamProject] IN ('Webshop')"));
});

it('fetches a work item with its comments', function () {
    config(['services.azure' => ['tenant' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => 'secret-1']]);
    Integration::create(['title' => 'Azure DevOps', 'type' => 'azure-devops', 'config' => ['organization' => 'contoso']]);
    MockClient::global([
        GetClientCredentialsTokenRequest::class => MockResponse::make(['access_token' => 'token-1', 'expires_in' => 3600]),
        GetWorkItemRequest::class => MockResponse::make([
            'id' => 42,
            'fields' => ['System.Title' => 'Checkout fails', 'System.WorkItemType' => 'Bug', 'System.TeamProject' => 'Webshop', 'System.CreatedDate' => '2026-12-01T09:00:00Z', 'Microsoft.VSTS.Common.ClosedDate' => '2026-12-03T09:00:00Z'],
        ]),
        GetWorkItemCommentsRequest::class => MockResponse::make(['comments' => [[
            'id' => 7,
            'text' => '<div>Reproduced on staging</div>',
            'createdBy' => ['displayName' => 'Jan', 'uniqueName' => 'jan@contoso.com'],
            'createdDate' => '2026-12-02T10:00:00Z',
        ]]]),
    ]);

    $ticket = app(TicketService::class)->fetchTicketDetails('AB#42');

    expect($ticket->closed_at->toIso8601ZuluString())->toBe('2026-12-03T09:00:00Z')
        ->and($ticket->actions->map(fn ($action) => [$action->id, $action->text, $action->personEmail])->all())
        ->toBe([['comment-7', 'Reproduced on staging', 'jan@contoso.com']]);
});

it('finds no tickets while Azure DevOps refuses to sign Timatic in', function () {
    config(['services.azure' => ['tenant' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => 'wrong']]);
    $integration = Integration::create(['title' => 'Azure DevOps', 'type' => 'azure-devops', 'config' => ['organization' => 'contoso']]);
    $customer = Customer::factory()->create();
    ProjectMapping::create(['integration_id' => $integration->id, 'project_id' => 'p-1', 'project_name' => 'Webshop', 'customer_id' => $customer->id]);
    MockClient::global([
        GetClientCredentialsTokenRequest::class => MockResponse::make(['error' => 'invalid_client'], 401),
    ]);

    expect(app(TicketService::class)->searchTickets($customer, 'checkout', null))->toBeEmpty()
        ->and(app(TicketService::class)->findMappingByTicketKey('AB#42'))->toBeNull();
});
