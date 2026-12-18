<?php

use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Models\SuggestionBlock;
use App\Services\SuggestionProjector;
use Carbon\Carbon;

test('blocks sharing customer, budget, ticket and is_internal bundle into one suggestion', function () {
    $first = new SuggestionBlock;
    $first->user_id = 1;
    $first->customer_id = 'customerX';
    $first->budget_id = 7;
    $first->ticket_number = 'TIC-1';
    $first->ticket_id = 'uuid-1';
    $first->ticket_type = 'incident';
    $first->is_internal = false;
    $first->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $first->ended_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $second = new SuggestionBlock;
    $second->user_id = 1;
    $second->customer_id = 'customerX';
    $second->budget_id = 7;
    $second->ticket_number = 'TIC-1';
    $second->ticket_id = 'uuid-1';
    $second->ticket_type = 'incident';
    $second->is_internal = false;
    $second->started_at = Carbon::parse('2026-07-16 14:00', 'Europe/Amsterdam');
    $second->ended_at = Carbon::parse('2026-07-16 15:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$first, $second]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]->suggestionBlocks)->toHaveCount(2)
        ->and($suggestions[0]->ticket_number)->toBe('TIC-1')
        ->and($suggestions[0]->customer_id)->toBe('customerX')
        ->and($suggestions[0]->date)->toBe('2026-07-16');
});

test('blocks on different budgets get separate suggestions', function () {
    $first = new SuggestionBlock;
    $first->user_id = 1;
    $first->customer_id = 'customerX';
    $first->budget_id = 7;
    $first->ticket_number = 'TIC-1';
    $first->is_internal = false;
    $first->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $first->ended_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $second = new SuggestionBlock;
    $second->user_id = 1;
    $second->customer_id = 'customerX';
    $second->budget_id = 8;
    $second->ticket_number = 'TIC-1';
    $second->is_internal = false;
    $second->started_at = Carbon::parse('2026-07-16 14:00', 'Europe/Amsterdam');
    $second->ended_at = Carbon::parse('2026-07-16 15:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$first, $second]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(2);
});

test('internal and external blocks on the same ticket get separate suggestions', function () {
    $internal = new SuggestionBlock;
    $internal->user_id = 1;
    $internal->customer_id = 'customerX';
    $internal->budget_id = 7;
    $internal->ticket_number = 'TIC-1';
    $internal->is_internal = true;
    $internal->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $internal->ended_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $external = new SuggestionBlock;
    $external->user_id = 1;
    $external->customer_id = 'customerX';
    $external->budget_id = 7;
    $external->ticket_number = 'TIC-1';
    $external->is_internal = false;
    $external->started_at = Carbon::parse('2026-07-16 14:00', 'Europe/Amsterdam');
    $external->ended_at = Carbon::parse('2026-07-16 15:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$internal, $external]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(2);
});

test('ticketless work stays out of the suggestion of a ticket', function () {
    $ticketless = new SuggestionBlock;
    $ticketless->user_id = 1;
    $ticketless->customer_id = 'customerX';
    $ticketless->budget_id = 7;
    $ticketless->ticket_number = null;
    $ticketless->is_internal = false;
    $ticketless->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $ticketless->ended_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $ticketed = new SuggestionBlock;
    $ticketed->user_id = 1;
    $ticketed->customer_id = 'customerX';
    $ticketed->budget_id = 7;
    $ticketed->ticket_number = 'TIC-1';
    $ticketed->is_internal = false;
    $ticketed->started_at = Carbon::parse('2026-07-16 14:00', 'Europe/Amsterdam');
    $ticketed->ended_at = Carbon::parse('2026-07-16 15:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$ticketless, $ticketed]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(2)
        ->and($suggestions[0]->suggestionBlocks->all())->toBe([$ticketless])
        ->and($suggestions[0]->ticket_number)->toBeNull()
        ->and($suggestions[1]->suggestionBlocks->all())->toBe([$ticketed])
        ->and($suggestions[1]->ticket_number)->toBe('TIC-1');
});

test('no suggestion is projected when a dismissed suggestion matches the group key', function () {
    $block = new SuggestionBlock;
    $block->user_id = 1;
    $block->customer_id = 'customerX';
    $block->budget_id = 7;
    $block->ticket_number = 'TIC-1';
    $block->is_internal = false;
    $block->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $block->ended_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $dismissed = new EntrySuggestion;
    $dismissed->customer_id = 'customerX';
    $dismissed->budget_id = 7;
    $dismissed->ticket_number = 'TIC-1';
    $dismissed->is_internal = false;

    $suggestions = (new SuggestionProjector)->project(
        collect([$block]),
        collect([$dismissed]),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toBeEmpty();
});

test('a budgetless block chains onto a budgeted block of the same ticket, and the suggestion keeps the budget', function () {
    $budgetless = new SuggestionBlock;
    $budgetless->user_id = 1;
    $budgetless->customer_id = 'customerX';
    $budgetless->budget_id = null;
    $budgetless->ticket_number = 'TIC-1';
    $budgetless->is_internal = false;
    $budgetless->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $budgetless->ended_at = Carbon::parse('2026-07-16 09:10', 'Europe/Amsterdam');
    $budgeted = new SuggestionBlock;
    $budgeted->user_id = 1;
    $budgeted->customer_id = 'customerX';
    $budgeted->budget_id = 7;
    $budgeted->ticket_number = 'TIC-1';
    $budgeted->is_internal = false;
    $budgeted->started_at = Carbon::parse('2026-07-16 14:00', 'Europe/Amsterdam');
    $budgeted->ended_at = Carbon::parse('2026-07-16 15:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$budgetless, $budgeted]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]->suggestionBlocks)->toHaveCount(2)
        ->and($suggestions[0]->budget_id)->toBe(7);
});

test('a ticket does not take the budget of ticketless work', function () {
    $ticketed = new SuggestionBlock;
    $ticketed->user_id = 1;
    $ticketed->customer_id = 'customerX';
    $ticketed->budget_id = null;
    $ticketed->ticket_number = 'TIC-1';
    $ticketed->is_internal = false;
    $ticketed->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $ticketed->ended_at = Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam');
    $budgeted = new SuggestionBlock;
    $budgeted->user_id = 1;
    $budgeted->customer_id = 'customerX';
    $budgeted->budget_id = 7;
    $budgeted->ticket_number = null;
    $budgeted->is_internal = false;
    $budgeted->started_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $budgeted->ended_at = Carbon::parse('2026-07-16 11:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$ticketed, $budgeted]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(2)
        ->and($suggestions[0]->ticket_number)->toBe('TIC-1')
        ->and($suggestions[0]->budget_id)->toBeNull()
        ->and($suggestions[1]->ticket_number)->toBeNull()
        ->and($suggestions[1]->budget_id)->toBe(7);
});

test('a suggestion takes the ticket id and type from a later block on the same ticket', function () {
    $ticketNumberOnly = new SuggestionBlock;
    $ticketNumberOnly->user_id = 1;
    $ticketNumberOnly->customer_id = 'customerX';
    $ticketNumberOnly->ticket_number = 'TIC-1';
    $ticketNumberOnly->is_internal = false;
    $ticketNumberOnly->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $ticketNumberOnly->ended_at = Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam');
    $fullTicket = new SuggestionBlock;
    $fullTicket->user_id = 1;
    $fullTicket->customer_id = 'customerX';
    $fullTicket->ticket_id = '10001';
    $fullTicket->ticket_number = 'TIC-1';
    $fullTicket->ticket_type = 'jira';
    $fullTicket->is_internal = false;
    $fullTicket->started_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $fullTicket->ended_at = Carbon::parse('2026-07-16 11:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$ticketNumberOnly, $fullTicket]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]->ticket_id)->toBe('10001')
        ->and($suggestions[0]->ticket_type)->toBe('jira');
});

test('blocks with conflicting budgets do not chain even without ticket numbers', function () {
    $first = new SuggestionBlock;
    $first->user_id = 1;
    $first->customer_id = 'customerX';
    $first->budget_id = 7;
    $first->ticket_number = null;
    $first->is_internal = false;
    $first->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $first->ended_at = Carbon::parse('2026-07-16 09:10', 'Europe/Amsterdam');
    $second = new SuggestionBlock;
    $second->user_id = 1;
    $second->customer_id = 'customerX';
    $second->budget_id = 8;
    $second->ticket_number = null;
    $second->is_internal = false;
    $second->started_at = Carbon::parse('2026-07-16 09:12', 'Europe/Amsterdam');
    $second->ended_at = Carbon::parse('2026-07-16 09:20', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$first, $second]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(2);
});

test('a ticketless block between two tickets joins neither', function () {
    $first = new SuggestionBlock;
    $first->user_id = 1;
    $first->customer_id = 'customerX';
    $first->budget_id = 7;
    $first->ticket_number = 'TIC-1';
    $first->is_internal = false;
    $first->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $first->ended_at = Carbon::parse('2026-07-16 09:10', 'Europe/Amsterdam');
    $ticketless = new SuggestionBlock;
    $ticketless->user_id = 1;
    $ticketless->customer_id = 'customerX';
    $ticketless->budget_id = 7;
    $ticketless->ticket_number = null;
    $ticketless->is_internal = false;
    $ticketless->started_at = Carbon::parse('2026-07-16 09:15', 'Europe/Amsterdam');
    $ticketless->ended_at = Carbon::parse('2026-07-16 09:20', 'Europe/Amsterdam');
    $third = new SuggestionBlock;
    $third->user_id = 1;
    $third->customer_id = 'customerX';
    $third->budget_id = 7;
    $third->ticket_number = 'TIC-2';
    $third->is_internal = false;
    $third->started_at = Carbon::parse('2026-07-16 09:25', 'Europe/Amsterdam');
    $third->ended_at = Carbon::parse('2026-07-16 09:35', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$first, $ticketless, $third]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(3)
        ->and($suggestions[0]->ticket_number)->toBe('TIC-1')
        ->and($suggestions[1]->ticket_number)->toBeNull()
        ->and($suggestions[2]->ticket_number)->toBe('TIC-2');
});

test('work on another ticket in between does not split a ticket into two suggestions', function () {
    $first = new SuggestionBlock;
    $first->user_id = 1;
    $first->customer_id = 'customerX';
    $first->budget_id = 7;
    $first->ticket_number = 'TIC-1';
    $first->is_internal = false;
    $first->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $first->ended_at = Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam');
    $otherTicket = new SuggestionBlock;
    $otherTicket->user_id = 1;
    $otherTicket->customer_id = 'customerX';
    $otherTicket->budget_id = 7;
    $otherTicket->ticket_number = 'TIC-2';
    $otherTicket->is_internal = false;
    $otherTicket->started_at = Carbon::parse('2026-07-16 09:20', 'Europe/Amsterdam');
    $otherTicket->ended_at = Carbon::parse('2026-07-16 11:00', 'Europe/Amsterdam');
    $second = new SuggestionBlock;
    $second->user_id = 1;
    $second->customer_id = 'customerX';
    $second->budget_id = 7;
    $second->ticket_number = 'TIC-1';
    $second->is_internal = false;
    $second->started_at = Carbon::parse('2026-07-16 09:45', 'Europe/Amsterdam');
    $second->ended_at = Carbon::parse('2026-07-16 10:45', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$first, $otherTicket, $second]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(2)
        ->and($suggestions[0]->ticket_number)->toBe('TIC-1')
        ->and($suggestions[0]->suggestionBlocks->all())->toBe([$first, $second])
        ->and($suggestions[1]->ticket_number)->toBe('TIC-2')
        ->and($suggestions[1]->suggestionBlocks->all())->toBe([$otherTicket]);
});

test('customerless blocks never bundle with each other', function () {
    $first = new SuggestionBlock;
    $first->user_id = 1;
    $first->customer_id = null;
    $first->ticket_number = null;
    $first->is_internal = false;
    $first->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $first->ended_at = Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam');
    $second = new SuggestionBlock;
    $second->user_id = 1;
    $second->customer_id = null;
    $second->ticket_number = null;
    $second->is_internal = false;
    $second->started_at = Carbon::parse('2026-07-16 09:31', 'Europe/Amsterdam');
    $second->ended_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$first, $second]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(2);
});

test('customerless parts of one split event bundle into one suggestion', function () {
    $event = new Event;
    $event->id = 1;
    $first = new SuggestionBlock;
    $first->user_id = 1;
    $first->is_internal = false;
    $first->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $first->ended_at = Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam');
    $first->setRelation('events', collect([$event]));
    $second = new SuggestionBlock;
    $second->user_id = 1;
    $second->is_internal = false;
    $second->started_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $second->ended_at = Carbon::parse('2026-07-16 10:30', 'Europe/Amsterdam');
    $second->setRelation('events', collect([$event]));

    $suggestions = (new SuggestionProjector)->project(
        collect([$first, $second]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]->suggestionBlocks)->toHaveCount(2);
});

test('parts of one event that joined work on different budgets stay in separate suggestions', function () {
    $event = new Event;
    $event->id = 1;
    $first = new SuggestionBlock;
    $first->user_id = 1;
    $first->customer_id = 'customerX';
    $first->budget_id = 7;
    $first->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $first->ended_at = Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam');
    $first->setRelation('events', collect([$event]));
    $second = new SuggestionBlock;
    $second->user_id = 1;
    $second->customer_id = 'customerX';
    $second->budget_id = 8;
    $second->started_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $second->ended_at = Carbon::parse('2026-07-16 10:30', 'Europe/Amsterdam');
    $second->setRelation('events', collect([$event]));

    $suggestions = (new SuggestionProjector)->project(
        collect([$first, $second]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(2)
        ->and($suggestions[0]->budget_id)->toBe(7)
        ->and($suggestions[1]->budget_id)->toBe(8);
});

test('ticketless work of a customer is one suggestion, even with work on a ticket in between', function () {
    $morning = new SuggestionBlock;
    $morning->user_id = 1;
    $morning->customer_id = 'customerX';
    $morning->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $morning->ended_at = Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam');
    $ticketed = new SuggestionBlock;
    $ticketed->user_id = 1;
    $ticketed->customer_id = 'customerX';
    $ticketed->ticket_number = 'TIC-1';
    $ticketed->started_at = Carbon::parse('2026-07-16 09:35', 'Europe/Amsterdam');
    $ticketed->ended_at = Carbon::parse('2026-07-16 12:00', 'Europe/Amsterdam');
    $afternoon = new SuggestionBlock;
    $afternoon->user_id = 1;
    $afternoon->customer_id = 'customerX';
    $afternoon->started_at = Carbon::parse('2026-07-16 15:00', 'Europe/Amsterdam');
    $afternoon->ended_at = Carbon::parse('2026-07-16 16:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$morning, $ticketed, $afternoon]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(2)
        ->and($suggestions[0]->suggestionBlocks->all())->toBe([$morning, $afternoon])
        ->and($suggestions[1]->suggestionBlocks->all())->toBe([$ticketed]);
});

test('a block with an unknown internal flag chains onto a known one, and the suggestion keeps the flag', function () {
    $unknown = new SuggestionBlock;
    $unknown->user_id = 1;
    $unknown->customer_id = 'customerX';
    $unknown->ticket_number = 'TIC-1';
    $unknown->is_internal = null;
    $unknown->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $unknown->ended_at = Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam');
    $external = new SuggestionBlock;
    $external->user_id = 1;
    $external->customer_id = 'customerX';
    $external->ticket_number = 'TIC-1';
    $external->is_internal = false;
    $external->started_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $external->ended_at = Carbon::parse('2026-07-16 11:00', 'Europe/Amsterdam');

    $suggestions = (new SuggestionProjector)->project(
        collect([$unknown, $external]),
        collect(),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]->suggestionBlocks->all())->toBe([$unknown, $external])
        ->and($suggestions[0]->is_internal)->toBeFalse();
});

test('a dismissed suggestion comes back when later work makes its internal flag known', function () {
    $commit = new SuggestionBlock;
    $commit->user_id = 1;
    $commit->customer_id = 'customerX';
    $commit->ticket_number = 'TIC-1';
    $commit->is_internal = null;
    $commit->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $commit->ended_at = Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam');
    $browserTab = new SuggestionBlock;
    $browserTab->user_id = 1;
    $browserTab->customer_id = 'customerX';
    $browserTab->ticket_number = 'TIC-1';
    $browserTab->is_internal = false;
    $browserTab->started_at = Carbon::parse('2026-07-16 14:00', 'Europe/Amsterdam');
    $browserTab->ended_at = Carbon::parse('2026-07-16 14:10', 'Europe/Amsterdam');
    $dismissed = new EntrySuggestion;
    $dismissed->customer_id = 'customerX';
    $dismissed->ticket_number = 'TIC-1';
    $dismissed->is_internal = null;

    $suggestions = (new SuggestionProjector)->project(
        collect([$commit, $browserTab]),
        collect([$dismissed]),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]->suggestionBlocks->all())->toBe([$commit, $browserTab]);
});

test('a dismissed suggestion with a different ticket does not suppress the group', function () {
    $block = new SuggestionBlock;
    $block->user_id = 1;
    $block->customer_id = 'customerX';
    $block->budget_id = 7;
    $block->ticket_number = 'TIC-1';
    $block->is_internal = false;
    $block->started_at = Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam');
    $block->ended_at = Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam');
    $dismissed = new EntrySuggestion;
    $dismissed->customer_id = 'customerX';
    $dismissed->budget_id = 7;
    $dismissed->ticket_number = 'TIC-2';
    $dismissed->is_internal = false;

    $suggestions = (new SuggestionProjector)->project(
        collect([$block]),
        collect([$dismissed]),
        Carbon::parse('2026-07-16', 'Europe/Amsterdam'),
    );

    expect($suggestions)->toHaveCount(1);
});
