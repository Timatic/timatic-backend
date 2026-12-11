<?php

use App\Integrations\Tickets\TicketProviderRegistry;
use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use App\Models\Integration;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Event as EventFacade;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Timatic\GitHub\Jobs\ProcessCreateWebhookJob;
use Timatic\GitHub\Jobs\ProcessPushWebhookJob;
use Timatic\GitHub\Models\RepositoryMapping;
use Timatic\GitHub\Models\UserLogin;
use Timatic\GitHub\Requests\GetIssueRequest;
use Timatic\GitHub\TicketProvider;

afterEach(function () {
    MockClient::destroyGlobal();
});

it('resolves a bare issue reference in a commit message against the delivering repository', function () {
    EventFacade::fake();
    app(TicketProviderRegistry::class)->register('github', TicketProvider::class);
    Cache::put('github.installation_token.4242', 'ghs_installation_token');
    User::factory()->create(['email' => 'dev@example.com']);
    $integration = Integration::create(['title' => 'GitHub', 'type' => 'github', 'config' => ['installations' => [['id' => 4242, 'account' => 'acme']]]]);
    $mapping = RepositoryMapping::create([
        'integration_id' => $integration->id,
        'installation_id' => 4242,
        'owner_login' => 'acme',
        'repository_name' => 'api',
        'repository_full_name' => 'acme/api',
    ]);
    MockClient::global([
        GetIssueRequest::class => MockResponse::make([
            'number' => 42,
            'title' => 'Login fails on Safari',
            'html_url' => 'https://github.com/acme/api/issues/42',
            'state' => 'open',
            'repository_url' => 'https://api.github.com/repos/acme/api',
            'created_at' => '2026-09-01T10:00:00Z',
        ]),
    ]);
    $payload = [
        'ref' => 'refs/heads/main',
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'abc123',
            'message' => 'fix login (#42)',
            'timestamp' => '2026-09-05T09:38:30+00:00',
            'author' => ['email' => 'dev@example.com', 'username' => 'octocat'],
        ]],
    ];

    new ProcessPushWebhookJob($payload, $mapping)->handle(app(TicketService::class));

    expect(Event::sole())
        ->ticket_number->toBe('acme/api#42')
        ->ticket_type->toBe('issue')
        ->and(Ticket::sole())
        ->integration_id->toBe($integration->id)
        ->number->toBe('acme/api#42')
        ->type->toBe('issue')
        ->title->toBe('Login fails on Safari')
        ->url->toBe('https://github.com/acme/api/issues/42');
});

it('resolves a fully qualified issue key in a branch name', function () {
    EventFacade::fake();
    app(TicketProviderRegistry::class)->register('github', TicketProvider::class);
    Cache::put('github.installation_token.4242', 'ghs_installation_token');
    $user = User::factory()->create();
    UserLogin::create(['user_id' => $user->id, 'login' => 'octocat']);
    $integration = Integration::create(['title' => 'GitHub', 'type' => 'github', 'config' => ['installations' => [['id' => 4242, 'account' => 'acme']]]]);
    RepositoryMapping::create([
        'integration_id' => $integration->id,
        'installation_id' => 4242,
        'owner_login' => 'acme',
        'repository_name' => 'api',
        'repository_full_name' => 'acme/api',
    ]);
    MockClient::global([
        GetIssueRequest::class => MockResponse::make([
            'number' => 42,
            'title' => 'Login fails on Safari',
            'html_url' => 'https://github.com/acme/api/issues/42',
            'state' => 'open',
            'repository_url' => 'https://api.github.com/repos/acme/api',
            'created_at' => '2026-09-01T10:00:00Z',
        ]),
    ]);
    $payload = [
        'ref' => 'acme/api#42-login',
        'ref_type' => 'branch',
        'sender' => ['login' => 'octocat'],
        'repository' => ['full_name' => 'acme/api'],
    ];

    new ProcessCreateWebhookJob($payload, null)->handle(app(TicketService::class));

    expect(Event::sole())
        ->event_type_id->toBe('branch_created')
        ->ticket_number->toBe('acme/api#42');
});

it('leaves an event without a ticket when nothing references one', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $payload = [
        'ref' => 'refs/heads/main',
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'abc123',
            'message' => 'composer update',
            'timestamp' => '2026-09-05T09:38:30+00:00',
            'author' => ['email' => 'dev@example.com', 'username' => 'octocat'],
        ]],
    ];

    new ProcessPushWebhookJob($payload, null)->handle(app(TicketService::class));

    expect(Event::sole())
        ->ticket_number->toBeNull()
        ->ticket_id->toBeNull();
});

it('leaves an issue reference unresolved while GitHub tickets are disabled', function () {
    // Given
    EventFacade::fake();
    Cache::put('github.installation_token.4242', 'ghs_installation_token');
    $user = User::factory()->create();
    UserLogin::create(['user_id' => $user->id, 'login' => 'octocat']);
    $integration = Integration::create(['title' => 'GitHub', 'type' => 'github', 'config' => ['installations' => [['id' => 4242, 'account' => 'acme']]]]);
    RepositoryMapping::create([
        'integration_id' => $integration->id,
        'installation_id' => 4242,
        'owner_login' => 'acme',
        'repository_name' => 'api',
        'repository_full_name' => 'acme/api',
    ]);
    MockClient::global([
        GetIssueRequest::class => MockResponse::make([
            'number' => 42,
            'title' => 'Login fails on Safari',
            'html_url' => 'https://github.com/acme/api/issues/42',
            'state' => 'open',
            'repository_url' => 'https://api.github.com/repos/acme/api',
            'created_at' => '2026-09-01T10:00:00Z',
        ]),
    ]);
    $payload = [
        'ref' => 'acme/api#42-login',
        'ref_type' => 'branch',
        'sender' => ['login' => 'octocat'],
        'repository' => ['full_name' => 'acme/api'],
    ];

    // When
    new ProcessCreateWebhookJob($payload, null)->handle(app(TicketService::class));

    // Then
    expect(Event::sole()->ticket_number)->toBeNull();
});
