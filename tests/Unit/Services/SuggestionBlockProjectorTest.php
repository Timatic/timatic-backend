<?php

use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Models\EventType;
use App\Models\SuggestionBlock;
use App\Services\ActivityProjector;
use App\Services\SuggestionBlockProjector;
use Carbon\Carbon;

test('blocks round to 5 minutes and a short one grows to a whole slot', function () {
    $session = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:02'),
        'ended_at' => Carbon::parse('2026-07-16 09:38'),
    ]);
    $session->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));

    $review = new Event([
        'user_id' => 1,
        'customer_id' => 'customerY',
        'ticket_number' => 'TIC-9',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:06'),
        'ended_at' => Carbon::parse('2026-07-16 09:07'),
    ]);
    $review->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$session, $review])), collect());

    $periods = $blocks
        ->map(fn ($block) => $block->ticket_number.' '.$block->started_at->format('H:i').'-'.$block->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 09:00-09:40', 'TIC-9 09:05-09:10']);
});

test('a block partially overlapping an entry period is trimmed to the unbooked part', function () {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 12:00'),
    ]);
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $entry = new Entry(['customer_id' => 'customerX', 'started_at' => Carbon::parse('2026-07-16 09:00'), 'ended_at' => Carbon::parse('2026-07-16 10:00')]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$event])), collect([$entry]));

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]->started_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($blocks[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 12:00'));
});

test('an entry period inside an activity splits it into two blocks', function () {
    $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);
    $morning = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:50'),
    ]);
    $morning->setRelation('eventType', $eventType);
    $noon = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 12:00'),
    ]);
    $noon->setRelation('eventType', $eventType);
    $entry = new Entry(['customer_id' => 'customerX', 'started_at' => Carbon::parse('2026-07-16 09:45'), 'ended_at' => Carbon::parse('2026-07-16 10:15')]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$morning, $noon])), collect([$entry]));

    expect($blocks)->toHaveCount(2)
        ->and($blocks[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:45'))
        ->and($blocks[0]->events)->not->toBeEmpty()
        ->and($blocks[1]->started_at)->toEqual(Carbon::parse('2026-07-16 10:15'))
        ->and($blocks[1]->events)->not->toBeEmpty();
});

test('an activity fully inside entry periods gets no block', function () {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $entry = new Entry(['customer_id' => 'customerX', 'started_at' => Carbon::parse('2026-07-16 09:00'), 'ended_at' => Carbon::parse('2026-07-16 11:00')]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$event])), collect([$entry]));

    expect($blocks)->toBeEmpty();
});

test('an entry booked within an activity keeps the blocks on either side apart', function () {
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));
    $changesRequested = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_changes_requested',
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $changesRequested->setRelation('eventType', new EventType(['id' => 'pr_changes_requested', 'weight' => 50]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $entry = new Entry([
        'customer_id' => 'customerX',
        'started_at' => Carbon::parse('2026-07-16 09:20'),
        'ended_at' => Carbon::parse('2026-07-16 09:25'),
    ]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$approved, $changesRequested, $commented])), collect([$entry]));

    expect($blocks)->toHaveCount(2)
        ->and($blocks[0]->started_at)->toEqual(Carbon::parse('2026-07-16 08:45'))
        ->and($blocks[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:20'))
        ->and($blocks[0]->events->all())->toEqualCanonicalizing([$approved, $changesRequested])
        ->and($blocks[1]->started_at)->toEqual(Carbon::parse('2026-07-16 09:25'))
        ->and($blocks[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:40'))
        ->and($blocks[1]->events->all())->toEqualCanonicalizing([$commented]);
});

test('a booked entry within the span of a joining event keeps the time on either side apart', function () {
    $work = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:55'),
        'ended_at' => Carbon::parse('2026-07-16 10:40'),
    ]);
    $work->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $long = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 12:00'),
    ]);
    $long->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 100]));
    $entry = new Entry([
        'customer_id' => 'customerX',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$work, $long])), collect([$entry]));

    expect($blocks)->toHaveCount(2)
        ->and($blocks[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($blocks[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($blocks[0]->events->all())->toBe([$work, $long])
        ->and($blocks[1]->started_at)->toEqual(Carbon::parse('2026-07-16 10:30'))
        ->and($blocks[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 12:00'))
        ->and($blocks[1]->events->all())->toBe([$work, $long]);
});

test('a booked entry only claims time from activities of its own customer', function () {
    $session = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'prompt_submitted',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 11:00'),
    ]);
    $session->setRelation('eventType', new EventType(['id' => 'prompt_submitted', 'weight' => 20]));
    $review = new Event([
        'user_id' => 1,
        'customer_id' => 'customerY',
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $review->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $otherTicket = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-3',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $otherTicket->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 10]));
    $entry = new Entry([
        'customer_id' => 'customerX',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:15'),
    ]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$session, $review, $otherTicket])), collect([$entry]));

    $periods = $blocks
        ->map(fn ($block) => $block->ticket_number.' '.$block->started_at->format('H:i').'-'.$block->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-3 09:30-10:00', 'TIC-3 10:15-10:30', 'TIC-1 09:00-09:30', 'TIC-1 10:30-11:00', 'TIC-2 09:30-10:30']);
});

test('a booked entry for another customer does not split an activity', function () {
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));
    $changesRequested = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_changes_requested',
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $changesRequested->setRelation('eventType', new EventType(['id' => 'pr_changes_requested', 'weight' => 50]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $entry = new Entry([
        'customer_id' => 'customerY',
        'started_at' => Carbon::parse('2026-07-16 09:21'),
        'ended_at' => Carbon::parse('2026-07-16 09:24'),
    ]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$approved, $changesRequested, $commented])), collect([$entry]));

    $periods = $blocks
        ->map(fn ($block) => $block->ticket_number.' '.$block->started_at->format('H:i').'-'.$block->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 08:45-09:40']);
});

test('an entry settles the time of the events it was booked on, whatever its customer', function () {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => null,
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $event->id = 1;
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $bookedBlock = new SuggestionBlock;
    $bookedBlock->setRelation('events', collect([$event]));
    $bookedSuggestion = new EntrySuggestion;
    $bookedSuggestion->setRelation('suggestionBlocks', collect([$bookedBlock]));
    $entry = new Entry(['customer_id' => 'customerX', 'started_at' => Carbon::parse('2026-07-16 09:00'), 'ended_at' => Carbon::parse('2026-07-16 09:30')]);
    $entry->setRelation('entrySuggestion', $bookedSuggestion);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$event])), collect([$entry]));

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]->customer_id)->toBeNull()
        ->and($blocks[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:30'))
        ->and($blocks[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'));
});

test('less than 5 minutes left of an activity by a booked entry is not proposed', function () {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:03'),
        'ended_at' => Carbon::parse('2026-07-16 10:02'),
    ]);
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $entry = new Entry(['customer_id' => 'customerX', 'started_at' => Carbon::parse('2026-07-16 09:05'), 'ended_at' => Carbon::parse('2026-07-16 10:00')]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$event])), collect([$entry]));

    expect($blocks)->toBeEmpty();
});

test('what an entry booked off the 5 minute grid leaves is rounded to 5 minutes', function () {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $entry = new Entry(['customer_id' => 'customerX', 'started_at' => Carbon::parse('2026-07-16 09:07'), 'ended_at' => Carbon::parse('2026-07-16 09:42')]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$event])), collect([$entry]));

    $periods = $blocks->map(fn ($block) => $block->started_at->format('H:i').'-'.$block->ended_at->format('H:i'))->all();
    expect($periods)->toBe(['09:00-09:05', '09:40-10:00']);
});

test('what a booked entry leaves of an activity only holds time of the events left', function (array $bookedPeriods, array $expectedPeriods) {
    $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);
    $first = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $first->setRelation('eventType', $eventType);
    $second = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:40'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $second->setRelation('eventType', $eventType);
    $entries = collect($bookedPeriods)->map(fn (array $period) => new Entry([
        'customer_id' => 'customerX',
        'started_at' => Carbon::parse('2026-07-16 '.$period[0]),
        'ended_at' => Carbon::parse('2026-07-16 '.$period[1]),
    ]));

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$first, $second])), $entries);

    $periods = $blocks->map(fn ($block) => $block->started_at->format('H:i').'-'.$block->ended_at->format('H:i'))->all();
    expect($periods)->toBe($expectedPeriods);
})->with([
    'the first event is booked' => [[['09:00', '09:30']], ['09:40-10:00']],
    'both events are booked' => [[['09:00', '09:30'], ['09:40', '10:00']], []],
]);

test('an entry booked on the block of an event without duration settles it', function (string $moment, string $entryStart, string $entryEnd, array $expectedBlocks) {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse("2026-07-16 $moment"),
        'ended_at' => Carbon::parse("2026-07-16 $moment"),
    ]);
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $entry = new Entry(['customer_id' => 'customerX', 'started_at' => Carbon::parse("2026-07-16 $entryStart"), 'ended_at' => Carbon::parse("2026-07-16 $entryEnd")]);

    $blocks = (new SuggestionBlockProjector)->project((new ActivityProjector)->project(collect([$event])), collect([$entry]));

    expect($blocks->map(fn (SuggestionBlock $block) => $block->started_at->format('H:i').'-'.$block->ended_at->format('H:i'))->all())->toBe($expectedBlocks);
})->with([
    'event on a 5 minute boundary' => ['09:00:00', '09:00', '09:05', []],
    'event between two boundaries' => ['09:02:22', '09:00', '09:05', []],
    'entry that ends where the event happens' => ['09:00:00', '08:55', '09:00', ['09:00-09:05']],
]);
