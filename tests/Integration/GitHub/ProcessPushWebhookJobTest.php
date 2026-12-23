<?php

use App\Integrations\Tickets\TicketService;
use App\Models\Customer;
use App\Models\Event;
use App\Models\GitCommitEmail;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Facades\Event as EventFacade;
use Timatic\GitHub\Jobs\ProcessPushWebhookJob;
use Timatic\GitHub\Models\RepositoryMapping;
use Timatic\GitHub\Models\UserLogin;

it('creates a commit_created event carrying the mapped customer', function () {
    EventFacade::fake();
    $user = User::factory()->create(['email' => 'dev@example.com']);
    $customer = Customer::factory()->create();
    $integration = Integration::create(['title' => 'GitHub', 'type' => 'github', 'config' => []]);
    $mapping = RepositoryMapping::create([
        'integration_id' => $integration->id,
        'installation_id' => 4242,
        'owner_login' => 'acme',
        'repository_name' => 'api',
        'repository_full_name' => 'acme/api',
        'customer_id' => $customer->id,
    ]);
    $payload = [
        'ref' => 'refs/heads/feature/login',
        'forced' => false,
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'abc123',
            'message' => "fix login\n\nreset the session",
            'timestamp' => '2026-09-05T09:38:30+00:00',
            'author' => ['email' => 'dev@example.com', 'username' => 'octocat'],
        ]],
    ];

    new ProcessPushWebhookJob($payload, $mapping)->handle(app(TicketService::class));

    $event = Event::sole();
    expect($event->event_type_id)->toBe('commit_created')
        ->and($event->user_id)->toBe($user->id)
        ->and($event->title)->toBe('fix login')
        ->and($event->description)->toBe('reset the session')
        ->and($event->customer_id)->toEqual($customer->id)
        ->and($event->started_at)->toBeNull()
        ->and($event->ended_at->toIso8601String())->toBe('2026-09-05T09:38:30+00:00')
        ->and($event->external_id)->toBe('acme/api@abc123');
});

it('learns the github login of the commit author', function () {
    EventFacade::fake();
    $user = User::factory()->create(['email' => 'dev@example.com']);
    $payload = [
        'ref' => 'refs/heads/main',
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'abc123',
            'message' => 'fix login',
            'timestamp' => '2026-09-05T09:38:30+00:00',
            'author' => ['email' => 'dev@example.com', 'username' => 'octocat'],
        ]],
    ];

    new ProcessPushWebhookJob($payload, null)->handle(app(TicketService::class));

    expect(UserLogin::query()->where('user_id', $user->id)->value('login'))->toBe('octocat');
});

it('attributes a commit from another email address to the user with that github login', function () {
    EventFacade::fake();
    $user = User::factory()->create(['email' => 'dev@example.com']);
    UserLogin::create(['user_id' => $user->id, 'login' => 'octocat']);
    $payload = [
        'ref' => 'refs/heads/main',
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'abc123',
            'message' => 'fix login',
            'timestamp' => '2026-09-05T09:38:30+00:00',
            'author' => ['email' => 'Dev@Home.example', 'username' => 'octocat'],
        ]],
    ];

    new ProcessPushWebhookJob($payload, null)->handle(app(TicketService::class));

    expect(Event::query()->sole()->user_id)->toBe($user->id)
        ->and(GitCommitEmail::query()->where('email', 'dev@home.example')->value('user_id'))->toBe($user->id);
});

it('ignores a commit whose author is not a Timatic user', function () {
    EventFacade::fake();
    $payload = [
        'ref' => 'refs/heads/main',
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'abc123',
            'message' => 'fix login',
            'timestamp' => '2026-09-05T09:38:30+00:00',
            'author' => ['email' => 'stranger@example.com', 'username' => 'stranger'],
        ]],
    ];

    new ProcessPushWebhookJob($payload, null)->handle(app(TicketService::class));

    expect(Event::count())->toBe(0);
});

it('does not create a second event when the same commit is delivered again', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $payload = [
        'ref' => 'refs/heads/main',
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'abc123',
            'message' => 'fix login',
            'timestamp' => '2026-09-05T09:38:30+00:00',
            'author' => ['email' => 'dev@example.com', 'username' => 'octocat'],
        ]],
    ];

    new ProcessPushWebhookJob($payload, null)->handle(app(TicketService::class));
    new ProcessPushWebhookJob($payload, null)->handle(app(TicketService::class));

    expect(Event::count())->toBe(1);
});

it('records a rebase when a forced push replays known commits with rewritten dates', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $original = [
        'ref' => 'refs/heads/feature/login',
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'abc123',
            'message' => 'fix login',
            'timestamp' => '2026-09-05T09:38:30+00:00',
            'author' => ['email' => 'dev@example.com', 'username' => 'octocat'],
        ]],
    ];
    $forced = [
        'ref' => 'refs/heads/feature/login',
        'forced' => true,
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'def456',
            'message' => 'fix login',
            'timestamp' => '2026-09-05T14:00:00+00:00',
            'author' => ['email' => 'dev@example.com', 'username' => 'octocat'],
        ]],
    ];

    new ProcessPushWebhookJob($original, null)->handle(app(TicketService::class));
    new ProcessPushWebhookJob($forced, null)->handle(app(TicketService::class));

    expect(Event::where('event_type_id', 'commit_created')->count())->toBe(1)
        ->and(Event::where('event_type_id', 'rebase')->sole()->title)
        ->toBe('Rebased 1 commits on feature/login');
});

it('stores a commit Claude made as work of an agent', function (string $message) {
    EventFacade::fake();
    $user = User::factory()->create(['email' => 'dev@example.com']);
    $payload = [
        'ref' => 'refs/heads/feature/login',
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => 'abc123',
            'message' => $message,
            'timestamp' => '2026-09-05T21:38:30+00:00',
            'author' => ['email' => 'dev@example.com', 'username' => 'octocat'],
        ]],
    ];

    new ProcessPushWebhookJob($payload, null)->handle(app(TicketService::class));

    $event = Event::sole();
    expect($event->event_type_id)->toBe('commit_created_by_agent')
        ->and($event->eventType?->is_agent_work)->toBeTrue()
        ->and($event->user_id)->toBe($user->id)
        ->and($event->title)->toBe('fix login');
})->with([
    'a line with only its name' => "fix login\n\nreset the session\n\nClaude",
    'a co-author trailer' => "fix login\n\nCo-Authored-By: Claude <noreply@anthropic.com>",
    'a squash merge that holds its commits' => "fix login\n\n* fix login\n\nClaude\n\n---------\n\nCo-authored-by: Dev <dev@example.com>",
]);

it('does not count a rebase of commits Claude made as work of the user', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $payload = fn (string $sha, bool $forced) => [
        'ref' => 'refs/heads/feature/login',
        'forced' => $forced,
        'repository' => ['full_name' => 'acme/api'],
        'commits' => [[
            'id' => $sha,
            'message' => "fix login\n\nClaude",
            'timestamp' => '2026-09-05T21:38:30+00:00',
            'author' => ['email' => 'dev@example.com', 'username' => 'octocat'],
        ]],
    ];
    new ProcessPushWebhookJob($payload('abc123', false), null)->handle(app(TicketService::class));

    new ProcessPushWebhookJob($payload('def456', true), null)->handle(app(TicketService::class));

    expect(Event::query()->pluck('event_type_id')->all())->toBe(['commit_created_by_agent']);
});
