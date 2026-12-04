<?php

use App\DataTransferObjects\Ticket;
use App\DataTransferObjects\TicketAction;
use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);
uses(RefreshDatabase::class);

it('merges the ticket changes with every user\'s commits on that ticket in chronological order', function () {
    // Given
    $this->loginUser();
    $colleague = User::factory()->create(['given_name' => 'Jane', 'family_name' => 'Doe', 'email' => 'jane@example.com']);

    $ticket = new Ticket(
        type: 'Bug',
        id: 'EB-389',
        number: 'EB-389',
        title: 'Login page broken',
        created_at: CarbonImmutable::parse('2024-01-15T10:00:00Z'),
        closed_at: null,
        url: 'https://example.atlassian.net/browse/EB-389',
        actions: collect([
            new TicketAction('comment-1', CarbonImmutable::parse('2024-01-15T10:30:00Z'), 'Can you look at this?', 'John Doe', null),
            new TicketAction('changelog-2', CarbonImmutable::parse('2024-01-15T12:00:00Z'), "Status changed from 'To Do' to 'Done'", 'John Doe', null, kind: 'statusChange'),
        ]),
    );

    $commit = Event::factory()->for($colleague)->create([
        'event_type_id' => 'commit_created',
        'ticket_id' => 'EB-389',
        'title' => 'fix: accept a password with spaces',
        'ended_at' => '2024-01-15T11:00:00Z',
    ]);
    Event::factory()->create(['event_type_id' => 'commit_created', 'ticket_id' => 'EB-390', 'ended_at' => '2024-01-15T11:30:00Z']);

    $this->instance(TicketService::class, Mockery::mock(TicketService::class, function ($mock) use ($ticket) {
        $mock->shouldReceive('fetchTicketDetails')->with('EB-389')->andReturn($ticket);
    }));

    // When
    $response = $this->get('tickets/EB-389/timeline')->assertSuccessful();

    // Then
    expect($response->json('data.*.id'))->toBe(['comment-1', 'commit-'.$commit->id, 'changelog-2'])
        ->and($response->json('data.*.attributes.kind'))->toBe(['comment', 'commit', 'statusChange'])
        ->and($response->json('data.1.type'))->toBe('timelineItems')
        ->and($response->json('data.1.attributes'))->toBe([
            'kind' => 'commit',
            'occurredAt' => '2024-01-15T11:00:00.000000Z',
            'text' => 'fix: accept a password with spaces',
            'personDisplayName' => 'Jane Doe',
            'personEmail' => 'jane@example.com',
        ]);
});

it('returns 404 for the timeline of an unknown ticket', function () {
    $this->loginUser();

    $this->instance(TicketService::class, Mockery::mock(TicketService::class, function ($mock) {
        $mock->shouldReceive('fetchTicketDetails')->with('UNKNOWN-1')->andReturn(null);
    }));

    $this->get('tickets/UNKNOWN-1/timeline')->assertNotFound();
});
