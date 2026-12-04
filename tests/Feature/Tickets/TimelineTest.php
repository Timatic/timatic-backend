<?php

use App\DataTransferObjects\Ticket;
use App\DataTransferObjects\TicketAction;
use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use App\Models\Integration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);
uses(RefreshDatabase::class);

it('merges the ticket changes with every user\'s git activity on that ticket in chronological order', function () {
    // Given
    $user = $this->loginUser(['email' => 'me@example.com']);
    $colleague = User::factory()->create(['given_name' => 'Jane', 'family_name' => 'Doe', 'email' => 'jane@example.com']);
    Integration::create(['title' => 'GitHub', 'type' => 'github', 'config' => []]);

    $ticket = new Ticket(
        type: 'Bug',
        id: 'EB-389',
        number: 'EB-389',
        title: 'Login page broken',
        created_at: CarbonImmutable::parse('2024-01-15T10:00:00Z'),
        closed_at: null,
        url: 'https://example.atlassian.net/browse/EB-389',
        actions: collect([
            new TicketAction('comment-1', CarbonImmutable::parse('2024-01-15T10:30:00Z'), 'Can you look at this?', 'John Doe', 'me@example.com'),
            new TicketAction('changelog-2', CarbonImmutable::parse('2024-01-15T12:00:00Z'), "Status changed from 'To Do' to 'Done'", 'John Doe', null, kind: 'statusChange'),
        ]),
    );

    $commit = Event::factory()->for($colleague)->create([
        'source_id' => 'github',
        'event_type_id' => 'commit_created',
        'ticket_id' => 'EB-389',
        'title' => 'fix: accept a password with spaces',
        'ended_at' => '2024-01-15T11:00:00Z',
    ]);
    $pullRequest = Event::factory()->for($user)->create([
        'source_id' => 'github',
        'event_type_id' => 'pr_merged',
        'ticket_id' => 'EB-389',
        'title' => 'EB-389 Accept passwords with spaces',
        'ended_at' => '2024-01-15T11:30:00Z',
    ]);

    $this->instance(TicketService::class, Mockery::mock(TicketService::class, function ($mock) use ($ticket) {
        $mock->shouldReceive('fetchTicketDetails')->with('EB-389')->andReturn($ticket);
    }));

    // When
    $response = $this->get('tickets/EB-389/timeline')->assertSuccessful();

    // Then
    expect($response->json('data.*.id'))->toBe(['comment-1', 'event-'.$commit->id, 'event-'.$pullRequest->id, 'changelog-2'])
        ->and($response->json('data.*.attributes.kind'))->toBe(['comment', 'commit', 'pullRequest', 'statusChange'])
        ->and($response->json('data.*.attributes.isOwn'))->toBe([true, false, true, false])
        ->and($response->json('data.1.type'))->toBe('timelineItems')
        ->and($response->json('data.1.attributes'))->toBe([
            'kind' => 'commit',
            'occurredAt' => '2024-01-15T11:00:00.000000Z',
            'text' => 'fix: accept a password with spaces',
            'personDisplayName' => 'Jane Doe',
            'personEmail' => 'jane@example.com',
            'isOwn' => false,
        ])
        ->and($response->json('data.2.attributes.text'))->toBe('Pull request merged: EB-389 Accept passwords with spaces');
});

it('returns 404 for the timeline of an unknown ticket', function () {
    $this->loginUser();

    $this->instance(TicketService::class, Mockery::mock(TicketService::class, function ($mock) {
        $mock->shouldReceive('fetchTicketDetails')->with('UNKNOWN-1')->andReturn(null);
    }));

    $this->get('tickets/UNKNOWN-1/timeline')->assertNotFound();
});
