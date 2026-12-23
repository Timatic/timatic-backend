<?php

use App\Integrations\Tickets\TicketService;
use App\Models\Customer;
use App\Models\Event;
use App\Models\GitCommitEmail;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventFacade;
use Timatic\Bitbucket\Jobs\ProcessWebhookJob;
use Timatic\Bitbucket\Models\RepositoryMapping;

uses(RefreshDatabase::class);

/**
 * @param  list<array{message: string, date: string}>  $commits
 * @return array<string, mixed>
 */
function pushPayload(string $email, array $commits, bool $forced = false): array
{
    return [
        'push' => [
            'changes' => [[
                'new' => ['name' => 'feature/test'],
                'forced' => $forced,
                'commits' => array_map(fn (array $commit) => [
                    'hash' => fake()->sha1(),
                    'message' => $commit['message'],
                    'date' => $commit['date'],
                    'author' => ['raw' => 'Test User <'.$email.'>'],
                ], $commits),
            ]],
        ],
        'repository' => ['full_name' => 'workspace/repo', 'links' => ['html' => ['href' => 'https://bitbucket.org/workspace/repo']]],
    ];
}

function pushMapping(): RepositoryMapping
{
    /** @var Customer $customer */
    $customer = Customer::factory()->create();

    $integration = Integration::create(['title' => 'Bitbucket', 'type' => 'bitbucket', 'config' => []]);

    return RepositoryMapping::create([
        'integration_id' => $integration->id,
        'workspace_slug' => 'workspace',
        'repository_slug' => 'repo',
        'repository_name' => 'repo',
        'customer_id' => $customer->id,
        'budget_id' => null,
    ]);
}

it('creates a commit_created event for a new commit', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $mapping = pushMapping();
    $payload = pushPayload('dev@example.com', [
        ['message' => 'add vite', 'date' => '2026-06-05T09:38:30+00:00'],
    ]);

    new ProcessWebhookJob($payload, $mapping, 'repo:push')->handle(app(TicketService::class));

    expect(Event::where('event_type_id', 'commit_created')->sole()->meta_data)->toEqual(['repository' => 'workspace/repo', 'repositoryUrl' => 'https://bitbucket.org/workspace/repo', 'host' => 'bitbucket.org'])
        ->and(Event::where('event_type_id', 'rebase')->count())->toBe(0);
});

it('attributes a commit made with a known git commit email to its user', function () {
    EventFacade::fake();
    $user = User::factory()->create(['email' => 'dev@example.com']);
    GitCommitEmail::query()->create(['user_id' => $user->id, 'email' => 'dev@home.example']);
    $mapping = pushMapping();
    $payload = pushPayload('Dev@Home.example', [
        ['message' => 'add vite', 'date' => '2026-06-05T09:38:30+00:00'],
    ]);

    new ProcessWebhookJob($payload, $mapping, 'repo:push')->handle(app(TicketService::class));

    expect(Event::sole()->user_id)->toBe($user->id);
});

it('stores a commit as a point event without a start time', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $mapping = pushMapping();
    $payload = pushPayload('dev@example.com', [
        ['message' => 'add vite', 'date' => '2026-06-05T09:38:30+00:00'],
    ]);

    new ProcessWebhookJob($payload, $mapping, 'repo:push')->handle(app(TicketService::class));

    $event = Event::sole();
    expect($event->started_at)->toBeNull()
        ->and($event->ended_at->toIso8601String())->toBe('2026-06-05T09:38:30+00:00');
});

it('creates one rebase event instead of duplicate commit events for known commits', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $mapping = pushMapping();
    $commits = [
        ['message' => 'add vite', 'date' => '2026-06-05T09:38:30+00:00'],
        ['message' => 'fix pest', 'date' => '2026-06-05T09:40:00+00:00'],
    ];

    new ProcessWebhookJob(pushPayload('dev@example.com', $commits), $mapping, 'repo:push')->handle(app(TicketService::class));
    new ProcessWebhookJob(pushPayload('dev@example.com', $commits), $mapping, 'repo:push')->handle(app(TicketService::class));

    expect(Event::where('event_type_id', 'commit_created')->count())->toBe(2)
        ->and(Event::where('event_type_id', 'rebase')->count())->toBe(1);
});

it('is a no-op when the exact same push webhook is redelivered', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $mapping = pushMapping();
    $payload = pushPayload('dev@example.com', [
        ['message' => 'add vite', 'date' => '2026-06-05T09:38:30+00:00'],
    ]);

    new ProcessWebhookJob($payload, $mapping, 'repo:push')->handle(app(TicketService::class));
    new ProcessWebhookJob($payload, $mapping, 'repo:push')->handle(app(TicketService::class));
    new ProcessWebhookJob($payload, $mapping, 'repo:push')->handle(app(TicketService::class));

    expect(Event::where('event_type_id', 'commit_created')->count())->toBe(1)
        ->and(Event::where('event_type_id', 'rebase')->count())->toBe(0);
});

it('creates events for new commits alongside a rebase event for known ones', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $mapping = pushMapping();
    $firstPush = pushPayload('dev@example.com', [
        ['message' => 'add vite', 'date' => '2026-06-05T09:38:30+00:00'],
    ]);
    $secondPush = pushPayload('dev@example.com', [
        ['message' => 'add vite', 'date' => '2026-06-05T09:38:30+00:00'],
        ['message' => 'fix phpstan', 'date' => '2026-06-05T10:00:00+00:00'],
    ]);

    new ProcessWebhookJob($firstPush, $mapping, 'repo:push')->handle(app(TicketService::class));
    new ProcessWebhookJob($secondPush, $mapping, 'repo:push')->handle(app(TicketService::class));

    expect(Event::where('event_type_id', 'commit_created')->count())->toBe(2)
        ->and(Event::where('event_type_id', 'rebase')->count())->toBe(1);
});

it('recognizes a rebased commit on a force-pushed branch by title even when the date changed', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $mapping = pushMapping();
    $originalPush = pushPayload('dev@example.com', [
        ['message' => 'add vite', 'date' => '2026-06-05T09:38:30+00:00'],
    ]);
    $forcedPush = pushPayload('dev@example.com', [
        ['message' => 'add vite', 'date' => '2026-06-05T11:00:00+00:00'],
    ], forced: true);

    new ProcessWebhookJob($originalPush, $mapping, 'repo:push')->handle(app(TicketService::class));
    new ProcessWebhookJob($forcedPush, $mapping, 'repo:push')->handle(app(TicketService::class));

    expect(Event::where('event_type_id', 'commit_created')->count())->toBe(1)
        ->and(Event::where('event_type_id', 'rebase')->count())->toBe(1);
});

it('creates a new commit_created event for a recurring commit title with a different date on a normal push', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $mapping = pushMapping();
    $firstPush = pushPayload('dev@example.com', [
        ['message' => 'composer update', 'date' => '2026-06-05T09:38:30+00:00'],
    ]);
    $secondPush = pushPayload('dev@example.com', [
        ['message' => 'composer update', 'date' => '2026-06-06T09:38:30+00:00'],
    ]);

    new ProcessWebhookJob($firstPush, $mapping, 'repo:push')->handle(app(TicketService::class));
    new ProcessWebhookJob($secondPush, $mapping, 'repo:push')->handle(app(TicketService::class));

    expect(Event::where('event_type_id', 'commit_created')->count())->toBe(2)
        ->and(Event::where('event_type_id', 'rebase')->count())->toBe(0);
});

it('stores a commit Claude made as work of an agent', function (string $message) {
    EventFacade::fake();
    $user = User::factory()->create(['email' => 'dev@example.com']);

    new ProcessWebhookJob(pushPayload('dev@example.com', [['message' => $message, 'date' => '2026-09-05T21:38:30+00:00']]), null)
        ->handle(app(TicketService::class));

    $event = Event::sole();
    expect($event->event_type_id)->toBe('commit_created_by_agent')
        ->and($event->eventType?->is_agent_work)->toBeTrue()
        ->and($event->user_id)->toBe($user->id)
        ->and($event->title)->toBe('fix login');
})->with([
    'a line with only its name' => "fix login\n\nreset the session\n\nClaude",
    'a co-author trailer' => "fix login\n\nCo-Authored-By: Claude <noreply@anthropic.com>",
]);

it('does not count a rebase of commits Claude made as work of the user', function () {
    EventFacade::fake();
    User::factory()->create(['email' => 'dev@example.com']);
    $commits = [['message' => "fix login\n\nClaude", 'date' => '2026-09-05T21:38:30+00:00']];
    new ProcessWebhookJob(pushPayload('dev@example.com', $commits), null)->handle(app(TicketService::class));

    new ProcessWebhookJob(pushPayload('dev@example.com', $commits, forced: true), null)->handle(app(TicketService::class));

    expect(Event::query()->pluck('event_type_id')->all())->toBe(['commit_created_by_agent']);
});
