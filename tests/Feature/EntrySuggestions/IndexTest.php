<?php

use App\Models\Budget;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Models\SuggestionBlock;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

uses(RefreshDatabase::class);

it('returns a collection response', function () {
    /** @var User $user */
    $user = $this->loginUser(permissions: ['entry-suggestions.read']);

    $budget = Budget::factory()->create();

    $entrySuggestion = EntrySuggestion::factory()->create([
        'user_id' => $user->id,
        'budget_id' => $budget->id,
    ]
    );
    SuggestionBlock::factory()->create(['user_id' => $user->id, 'entry_suggestion_id' => $entrySuggestion->id]);

    $this->getJson('entry-suggestions')
        ->assertSuccessful()
        ->assertJson([
            'data' => [
                [
                    'type' => 'entrySuggestions',
                    'attributes' => [
                        'budgetId' => $budget->id,
                    ],
                ],
            ],
        ]);
});

it('returns the minutes spent on the blocks of a suggestion', function () {
    /** @var User $user */
    $user = $this->loginUser(permissions: ['entry-suggestions.read']);

    $entrySuggestion = EntrySuggestion::factory()->create([
        'user_id' => $user->id,
        'budget_id' => Budget::factory(),
    ]);

    SuggestionBlock::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $entrySuggestion->id,
        'started_at' => '2026-11-02 09:00:00',
        'ended_at' => '2026-11-02 09:25:00',
    ]);

    $this->getJson('entry-suggestions')
        ->assertSuccessful()
        ->assertJson([
            'data' => [
                [
                    'attributes' => [
                        'minutesSpent' => 25,
                    ],
                ],
            ],
        ]);
});

it('returns the meta data of the events of a suggestion', function () {
    /** @var User $user */
    $user = $this->loginUser(permissions: ['entry-suggestions.read']);

    $block = SuggestionBlock::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => EntrySuggestion::factory()->create(['user_id' => $user->id])->id,
    ]);
    $block->events()->attach(Event::factory()->create(['meta_data' => ['repository' => 'acme/api']]));

    $this->getJson('entry-suggestions?include=suggestionBlocks.events')
        ->assertSuccessful()
        ->assertJsonPath('included.1.type', 'events')
        ->assertJsonPath('included.1.attributes.metaData', ['repository' => 'acme/api']);
});

it('leaves out a suggestion that has an entry until that entry is deleted', function () {
    Queue::fake();

    /** @var User $user */
    $user = $this->loginUser(permissions: ['entry-suggestions.read']);

    $entrySuggestion = EntrySuggestion::factory()->create(['user_id' => $user->id]);
    SuggestionBlock::factory()->create(['user_id' => $user->id, 'entry_suggestion_id' => $entrySuggestion->id]);
    $entry = Entry::factory()->create(['user_id' => $user->id, 'entry_suggestion_id' => $entrySuggestion->id]);

    $this->getJson('entry-suggestions')
        ->assertSuccessful()
        ->assertJsonCount(0, 'data');

    $entry->delete();

    $this->getJson('entry-suggestions')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $entrySuggestion->id);
});

it('includes the ticket of a suggestion as the ticket system last described it', function () {
    /** @var User $user */
    $user = $this->loginUser(permissions: ['entry-suggestions.read']);
    Ticket::factory()->create(['number' => 'TIC-9', 'external_id' => '10042', 'title' => 'Login fails on Safari', 'url' => 'https://tickets.example/TIC-9', 'opened_at' => '2026-09-01 10:00:00']);
    $entrySuggestion = EntrySuggestion::factory()->create(['user_id' => $user->id, 'ticket_number' => 'TIC-9']);
    SuggestionBlock::factory()->create(['user_id' => $user->id, 'entry_suggestion_id' => $entrySuggestion->id]);

    $this->getJson('entry-suggestions?include=ticket')
        ->assertSuccessful()
        ->assertJsonPath('data.0.relationships.ticket.data', ['id' => '10042', 'type' => 'tickets'])
        ->assertJsonPath('included.0.id', '10042')
        ->assertJsonPath('included.0.attributes', [
            'number' => 'TIC-9',
            'title' => 'Login fails on Safari',
            'createdAt' => '2026-09-01T10:00:00.000000Z',
            'closedAt' => null,
            'url' => 'https://tickets.example/TIC-9',
            'customerId' => null,
            'budgetId' => null,
        ]);
});

it('leaves out a suggestion without blocks', function () {
    /** @var User $user */
    $user = $this->loginUser(permissions: ['entry-suggestions.read']);

    EntrySuggestion::factory()->create(['user_id' => $user->id]);

    $this->getJson('entry-suggestions')
        ->assertSuccessful()
        ->assertJsonCount(0, 'data');
});
