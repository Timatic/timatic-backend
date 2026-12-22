<?php

use App\Models\Customer;
use App\Models\Event;
use App\Models\Integration;
use App\Models\User;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\OAuth2\GetClientCredentialsTokenRequest;
use Timatic\AzureDevOps\Models\RepositoryMapping;
use Timatic\AzureDevOps\Requests\GetWorkItemRequest;

afterEach(fn () => MockClient::destroyGlobal());

it('refuses a delivery without the secret of the integration', function () {
    $integration = Integration::create(['title' => 'Azure DevOps', 'type' => 'azure-devops', 'config' => ['organization' => 'contoso', 'webhook_secret' => 'secret']]);

    $this->postJson(route('azure-devops.webhook', $integration), ['eventType' => 'git.push'], ['X-Timatic-Secret' => 'wrong'])
        ->assertForbidden();
});

it('turns a pushed commit into an event on the work item it mentions', function () {
    config(['services.azure' => ['tenant' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => 'secret-1']]);
    $integration = Integration::create(['title' => 'Azure DevOps', 'type' => 'azure-devops', 'config' => ['organization' => 'contoso', 'webhook_secret' => 'secret']]);
    $user = User::factory()->create(['email' => 'jan@contoso.com']);
    $customer = Customer::factory()->create();
    RepositoryMapping::create(['integration_id' => $integration->id, 'repository_id' => 'r-1', 'project_name' => 'Webshop', 'repository_name' => 'api', 'customer_id' => $customer->id]);
    MockClient::global([
        GetClientCredentialsTokenRequest::class => MockResponse::make(['access_token' => 'token-1', 'expires_in' => 3600]),
        GetWorkItemRequest::class => MockResponse::make([
            'id' => 42,
            'fields' => ['System.Title' => 'Checkout fails', 'System.WorkItemType' => 'Bug', 'System.TeamProject' => 'Webshop', 'System.CreatedDate' => '2026-12-01T09:00:00Z'],
        ]),
    ]);

    $this->postJson(route('azure-devops.webhook', $integration), [
        'eventType' => 'git.push',
        'resource' => [
            'commits' => [[
                'commitId' => 'abc123',
                'author' => ['email' => 'Jan@contoso.com', 'date' => '2026-12-14T10:00:00Z'],
                'comment' => "Fix checkout #42\n\nRounding error",
            ]],
            'refUpdates' => [['name' => 'refs/heads/main']],
            'repository' => ['id' => 'r-1', 'name' => 'api', 'project' => ['name' => 'Webshop'], 'remoteUrl' => 'https://dev.azure.com/contoso/Webshop/_git/api'],
        ],
    ], ['X-Timatic-Secret' => 'secret'])->assertOk();

    expect(Event::sole())->toMatchArray([
        'user_id' => $user->id,
        'source_id' => 'azure-devops',
        'event_type_id' => 'commit_created',
        'customer_id' => $customer->id,
        'title' => 'Fix checkout #42',
        'description' => 'Rounding error',
        'ticket_id' => 'AB#42',
        'ticket_type' => 'Bug',
        'external_id' => 'r-1@abc123',
        'meta_data' => ['repository' => 'Webshop/api', 'repositoryUrl' => 'https://dev.azure.com/contoso/Webshop/_git/api', 'host' => 'dev.azure.com'],
    ]);
});

it('turns a work item comment into an event for its commenter', function () {
    config(['services.azure' => ['tenant' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => 'secret-1']]);
    $integration = Integration::create(['title' => 'Azure DevOps', 'type' => 'azure-devops', 'config' => ['organization' => 'contoso', 'webhook_secret' => 'secret']]);
    $user = User::factory()->create(['email' => 'jan@contoso.com']);
    MockClient::global([
        GetClientCredentialsTokenRequest::class => MockResponse::make(['access_token' => 'token-1', 'expires_in' => 3600]),
        GetWorkItemRequest::class => MockResponse::make([
            'id' => 42,
            'fields' => ['System.Title' => 'Checkout fails', 'System.WorkItemType' => 'Bug', 'System.TeamProject' => 'Webshop', 'System.CreatedDate' => '2026-12-01T09:00:00Z'],
        ]),
    ]);

    $this->postJson(route('azure-devops.webhook', $integration), [
        'eventType' => 'workitem.commented',
        'resource' => [
            'id' => 42,
            'rev' => 5,
            'fields' => ['System.Title' => 'Checkout fails', 'System.History' => '<p>Deployed to staging</p>', 'System.ChangedBy' => 'Jan <jan@contoso.com>', 'System.ChangedDate' => '2026-12-14T11:00:00Z'],
        ],
    ], ['X-Timatic-Secret' => 'secret'])->assertOk();

    expect(Event::sole())->toMatchArray([
        'user_id' => $user->id,
        'event_type_id' => 'issue_commented',
        'title' => 'Checkout fails',
        'description' => 'Deployed to staging',
        'ticket_id' => 'AB#42',
    ]);
});

it('records a merge only from the update that completes a pull request', function () {
    $integration = Integration::create(['title' => 'Azure DevOps', 'type' => 'azure-devops', 'config' => ['organization' => 'contoso', 'webhook_secret' => 'secret']]);
    $user = User::factory()->create(['email' => 'jan@contoso.com']);
    $pullRequest = [
        'pullRequestId' => 9,
        'title' => 'Faster checkout',
        'sourceRefName' => 'refs/heads/feature/checkout',
        'createdBy' => ['uniqueName' => 'jan@contoso.com'],
        'closedDate' => '2026-12-14T12:00:00Z',
        'repository' => ['id' => 'r-1', 'name' => 'api'],
    ];

    $this->postJson(route('azure-devops.webhook', $integration), ['eventType' => 'git.pullrequest.updated', 'resource' => [...$pullRequest, 'status' => 'active']], ['X-Timatic-Secret' => 'secret'])->assertOk();
    $this->postJson(route('azure-devops.webhook', $integration), ['eventType' => 'git.pullrequest.updated', 'resource' => [...$pullRequest, 'status' => 'completed']], ['X-Timatic-Secret' => 'secret'])->assertOk();

    expect(Event::sole())->toMatchArray([
        'user_id' => $user->id,
        'event_type_id' => 'pr_merged',
        'title' => 'Faster checkout',
        'external_id' => 'pr:pr_merged:r-1:9',
    ]);
});
