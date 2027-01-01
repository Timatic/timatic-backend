<?php

use App\DataTransferObjects\PreviousSequenceBooking;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventType;
use App\Services\ActivityProjector;
use Carbon\Carbon;

test('an event without start becomes an activity starting 15 minutes before its end', function () {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));

    $activities = (new ActivityProjector)->project(collect([$event]), collect());

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:45'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($activities[0]->events->all())->toBe([$event]);
});

test('an event with start and end becomes an activity of the same period', function () {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));

    $activities = (new ActivityProjector)->project(collect([$event]), collect());

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'));
});

test('activities round to 5 minutes and a short one grows to a whole slot', function () {
    $session = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:02'),
        'ended_at' => Carbon::parse('2026-07-16 09:38'),
    ]);
    $session->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));

    $review = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'ticket_number' => 'TIC-9',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:06'),
        'ended_at' => Carbon::parse('2026-07-16 09:07'),
    ]);
    $review->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));

    $activities = (new ActivityProjector)->project(collect([$session, $review]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 09:00-09:40', 'TIC-9 09:05-09:10']);
});

test('same-ticket events within the chain gap merge into one activity across sources', function () {
    $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);
    $first = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'source_id' => 'bitbucket',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $first->setRelation('eventType', $eventType);
    $second = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'source_id' => 'jira',
        'started_at' => Carbon::parse('2026-07-16 09:40'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $second->setRelation('eventType', $eventType);

    $activities = (new ActivityProjector)->project(collect([$first, $second]), collect());

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($activities[0]->events)->toHaveCount(2);
});

test('same-ticket events further apart than the chain gap become separate activities', function () {
    $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);
    $first = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $first->setRelation('eventType', $eventType);
    $second = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:46'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $second->setRelation('eventType', $eventType);

    $activities = (new ActivityProjector)->project(collect([$first, $second]), collect());

    expect($activities)->toHaveCount(2);
});

test('events of different customers never merge', function () {
    $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);
    $first = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $first->setRelation('eventType', $eventType);
    $second = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:35'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $second->setRelation('eventType', $eventType);

    $activities = (new ActivityProjector)->project(collect([$first, $second]), collect());

    expect($activities)->toHaveCount(2)
        ->and($activities->pluck('customer_id')->sort()->values()->all())->toBe([1, 2]);
});

test('events without customer are never combined', function () {
    $eventType = new EventType(['id' => 'meeting_attended', 'weight' => 1]);
    $first = new Event([
        'user_id' => 1,
        'customer_id' => null,
        'ticket_number' => null,
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:15'),
    ]);
    $first->setRelation('eventType', $eventType);
    $second = new Event([
        'user_id' => 1,
        'customer_id' => null,
        'ticket_number' => null,
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 09:15'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $second->setRelation('eventType', $eventType);

    $activities = (new ActivityProjector)->project(collect([$first, $second]), collect());

    expect($activities)->toHaveCount(2);
});

test('a null-ticket event glues onto the preceding group of the same customer even with another event type', function () {
    $ticketed = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $ticketed->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $ticketless = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => null,
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 09:35'),
        'ended_at' => Carbon::parse('2026-07-16 09:50'),
    ]);
    $ticketless->setRelation('eventType', new EventType(['id' => 'meeting_attended', 'weight' => 1]));

    $activities = (new ActivityProjector)->project(collect([$ticketed, $ticketless]), collect());

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->ticket_number)->toBe('TIC-1')
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:50'))
        ->and($activities[0]->events)->toHaveCount(2);
});

test('adjacent events of one customer on different budgets stay separate activities', function (?string $ticketNumber) {
    $first = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'budget_id' => 7,
        'ticket_number' => $ticketNumber,
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $first->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $second = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'budget_id' => 8,
        'ticket_number' => $ticketNumber,
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $second->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));

    $activities = (new ActivityProjector)->project(collect([$first, $second]), collect());

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->budget_id)->toBe(7)
        ->and($activities[0]->events->all())->toBe([$first])
        ->and($activities[1]->budget_id)->toBe(8)
        ->and($activities[1]->events->all())->toBe([$second]);
})->with([
    'on the same ticket' => 'TIC-1',
    'without a ticket' => null,
]);

test('work without a budget does not connect work on two different budgets', function () {
    $budgetless = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'budget_id' => null,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $budgetless->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $onBudget7 = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'budget_id' => 7,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:30'),
        'ended_at' => Carbon::parse('2026-07-16 11:00'),
    ]);
    $onBudget7->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 2]));
    $onBudget8 = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'budget_id' => 8,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $onBudget8->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 3]));

    $activities = (new ActivityProjector)->project(collect([$budgetless, $onBudget7, $onBudget8]), collect());

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->budget_id)->toBe(7)
        ->and($activities[0]->events->all())->toBe([$budgetless, $onBudget7])
        ->and($activities[1]->budget_id)->toBe(8)
        ->and($activities[1]->events->all())->toBe([$onBudget8]);
});

test('a ticket does not take the budget of a ticketless event that joins it', function () {
    $ticketed = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'budget_id' => null,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $ticketed->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $ticketless = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'budget_id' => 7,
        'ticket_number' => null,
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $ticketless->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 2]));

    $activities = (new ActivityProjector)->project(collect([$ticketed, $ticketless]), collect());

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->events->all())->toBe([$ticketed, $ticketless])
        ->and($activities[0]->budget_id)->toBeNull();
});

test('a null-ticket event without preceding group joins a following group of the same customer', function () {
    $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);
    $ticketless = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => null,
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $ticketless->setRelation('eventType', new EventType(['id' => 'meeting_attended', 'weight' => 1]));
    $ticketed = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $ticketed->setRelation('eventType', $eventType);

    $activities = (new ActivityProjector)->project(collect([$ticketless, $ticketed]), collect());

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->ticket_number)->toBe('TIC-1')
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'));
});

test('an event joining an activity only adds the time no other work of that customer overlaps', function () {
    $commitOnFirstTicket = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 08:55'),
        'ended_at' => Carbon::parse('2026-07-16 09:10'),
    ]);
    $commitOnFirstTicket->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $commitOnSecondTicket = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:25'),
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $commitOnSecondTicket->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $meeting = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => null,
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $meeting->setRelation('eventType', new EventType(['id' => 'meeting_attended', 'weight' => 2]));

    $activities = (new ActivityProjector)->project(collect([$commitOnFirstTicket, $commitOnSecondTicket, $meeting]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 08:55-09:10', 'TIC-2 09:10-10:00'])
        ->and($activities[1]->events->all())->toBe([$commitOnSecondTicket, $meeting]);
});

test('a null-ticket event between two groups goes to the preceding one', function () {
    $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);
    $preceding = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $preceding->setRelation('eventType', $eventType);
    $ticketless = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => null,
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:35'),
        'ended_at' => Carbon::parse('2026-07-16 09:45'),
    ]);
    $ticketless->setRelation('eventType', $eventType);
    $following = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:50'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $following->setRelation('eventType', $eventType);

    $activities = (new ActivityProjector)->project(collect([$preceding, $ticketless, $following]), collect());

    $ticketOne = $activities->first(fn ($activity) => $activity->ticket_number === 'TIC-1');
    expect($activities)->toHaveCount(2)
        ->and($ticketOne->events)->toHaveCount(2);
});

test('a null-ticket event of another customer is not glued', function () {
    $ticketed = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $ticketed->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $ticketless = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'ticket_number' => null,
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:35'),
        'ended_at' => Carbon::parse('2026-07-16 09:45'),
    ]);
    $ticketless->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));

    $activities = (new ActivityProjector)->project(collect([$ticketed, $ticketless]), collect());

    expect($activities)->toHaveCount(2);
});

test('within one customer the higher-weight group keeps its period and the lower one is trimmed', function () {
    $light = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 00:10'),
        'ended_at' => Carbon::parse('2026-07-16 00:20'),
    ]);
    $light->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 99]));
    $heavy = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 00:05'),
        'ended_at' => Carbon::parse('2026-07-16 00:15'),
    ]);
    $heavy->setRelation('eventType', new EventType(['id' => 'meeting_attended', 'weight' => 1]));

    $activities = (new ActivityProjector)->project(collect([$light, $heavy]), collect());

    $heavyActivity = $activities->first(fn ($activity) => $activity->ticket_number === 'TIC-2');
    $lightActivity = $activities->first(fn ($activity) => $activity->ticket_number === 'TIC-1');
    expect($activities)->toHaveCount(2)
        ->and($heavyActivity->started_at)->toEqual(Carbon::parse('2026-07-16 00:05'))
        ->and($heavyActivity->ended_at)->toEqual(Carbon::parse('2026-07-16 00:15'))
        ->and($lightActivity->started_at)->toEqual(Carbon::parse('2026-07-16 00:15'))
        ->and($lightActivity->ended_at)->toEqual(Carbon::parse('2026-07-16 00:20'));
});

test('a group fully covered by a dominant group of the same customer hands its events to that group', function () {
    $covering = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $covering->setRelation('eventType', new EventType(['id' => 'meeting_attended', 'weight' => 1]));
    $covered = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:05'),
        'ended_at' => Carbon::parse('2026-07-16 10:10'),
    ]);
    $covered->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 99]));

    $activities = (new ActivityProjector)->project(collect([$covering, $covered]), collect());

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->events->all())->toBe([$covering, $covered])
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:30'));
});

test('within one customer on equal weight the earlier-starting group is dominant', function () {
    $earlier = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $earlier->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 5]));
    $later = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $later->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 5]));

    $activities = (new ActivityProjector)->project(collect([$earlier, $later]), collect());

    $earlierActivity = $activities->first(fn ($activity) => $activity->ticket_number === 'TIC-1');
    $laterActivity = $activities->first(fn ($activity) => $activity->ticket_number === 'TIC-2');
    expect($earlierActivity->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($laterActivity->started_at)->toEqual(Carbon::parse('2026-07-16 10:00'));
});

test('within one customer a subordinate group starts after the latest dominant overlapping group', function () {
    $heavyType = new EventType(['id' => 'meeting_attended', 'weight' => 1]);
    $firstDominant = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $firstDominant->setRelation('eventType', $heavyType);
    $secondDominant = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:20'),
    ]);
    $secondDominant->setRelation('eventType', $heavyType);
    $subordinate = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-3',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:15'),
        'ended_at' => Carbon::parse('2026-07-16 11:00'),
    ]);
    $subordinate->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 99]));

    $activities = (new ActivityProjector)->project(collect([$firstDominant, $secondDominant, $subordinate]), collect());

    $subordinateActivity = $activities->first(fn ($activity) => $activity->ticket_number === 'TIC-3');
    expect($subordinateActivity->started_at)->toEqual(Carbon::parse('2026-07-16 10:30'));
});

test('shuffled input produces the same activities as chronological input', function () {
    $makeEvents = function () {
        $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);
        $events = [];
        foreach ([['09:00', '09:20', 'TIC-1'], ['09:25', '09:40', 'TIC-1'], ['10:30', '11:00', 'TIC-2']] as [$start, $end, $ticket]) {
            $event = new Event([
                'user_id' => 1,
                'customer_id' => 1,
                'ticket_number' => $ticket,
                'event_type_id' => 'commit_created',
                'started_at' => Carbon::parse("2026-07-16 $start"),
                'ended_at' => Carbon::parse("2026-07-16 $end"),
            ]);
            $event->setRelation('eventType', $eventType);
            $events[] = $event;
        }

        return $events;
    };

    $chronological = (new ActivityProjector)->project(collect($makeEvents()), collect());
    $shuffled = (new ActivityProjector)->project(collect(array_reverse($makeEvents())), collect());

    $signature = fn ($activities) => $activities
        ->map(fn ($activity) => $activity->ticket_number.'|'.$activity->started_at.'|'.$activity->ended_at.'|'.$activity->events->count())
        ->sort()->values()->all();
    expect($signature($shuffled))->toBe($signature($chronological));
});

test('an activity partially overlapping an entry period is trimmed to the unbooked part', function () {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 12:00'),
    ]);
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $entry = new Entry(['customer_id' => 1, 'started_at' => Carbon::parse('2026-07-16 09:00'), 'ended_at' => Carbon::parse('2026-07-16 10:00')]);

    $activities = (new ActivityProjector)->project(collect([$event]), collect([$entry]));

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 12:00'));
});

test('an entry period inside an activity splits it into two activities', function () {
    $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);
    $morning = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:50'),
    ]);
    $morning->setRelation('eventType', $eventType);
    $noon = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 12:00'),
    ]);
    $noon->setRelation('eventType', $eventType);
    $entry = new Entry(['customer_id' => 1, 'started_at' => Carbon::parse('2026-07-16 09:45'), 'ended_at' => Carbon::parse('2026-07-16 10:15')]);

    $activities = (new ActivityProjector)->project(collect([$morning, $noon]), collect([$entry]));

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:45'))
        ->and($activities[0]->events)->not->toBeEmpty()
        ->and($activities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 10:15'))
        ->and($activities[1]->events)->not->toBeEmpty();
});

test('an activity fully inside entry periods is not created', function () {
    $event = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $event->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $entry = new Entry(['customer_id' => 1, 'started_at' => Carbon::parse('2026-07-16 09:00'), 'ended_at' => Carbon::parse('2026-07-16 11:00')]);

    $activities = (new ActivityProjector)->project(collect([$event]), collect([$entry]));

    expect($activities)->toBeEmpty();
});

test('a meeting spanning two commits is split into three activities around the commits', function () {
    $commitType = new EventType(['id' => 'commit_created', 'weight' => 1]);
    $meetingType = new EventType(['id' => 'meeting_attended', 'weight' => 100]);

    $commit1 = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:10'),
        'ended_at' => Carbon::parse('2026-07-16 10:25'),
    ]);
    $commit1->setRelation('eventType', $commitType);

    $commit2 = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 11:00'),
        'ended_at' => Carbon::parse('2026-07-16 11:15'),
    ]);
    $commit2->setRelation('eventType', $commitType);

    $meeting = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 12:00'),
    ]);
    $meeting->setRelation('eventType', $meetingType);

    $activities = (new ActivityProjector)->project(collect([$commit1, $commit2, $meeting]), collect());

    $commitActivities = $activities->filter(fn ($a) => $a->ticket_number === 'TIC-1')
        ->sortBy('started_at')->values();
    $meetingActivities = $activities->filter(fn ($a) => $a->ticket_number === 'TIC-2')
        ->sortBy('started_at')->values();

    expect($activities)->toHaveCount(5)
        ->and($commitActivities)->toHaveCount(2)
        ->and($commitActivities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 10:10'))
        ->and($commitActivities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:25'))
        ->and($commitActivities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 11:00'))
        ->and($commitActivities[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 11:15'))
        ->and($meetingActivities)->toHaveCount(3)
        ->and($meetingActivities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($meetingActivities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:10'))
        ->and($meetingActivities[0]->events->contains($meeting))->toBeTrue()
        ->and($meetingActivities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 10:25'))
        ->and($meetingActivities[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 11:00'))
        ->and($meetingActivities[1]->events->contains($meeting))->toBeTrue()
        ->and($meetingActivities[2]->started_at)->toEqual(Carbon::parse('2026-07-16 11:15'))
        ->and($meetingActivities[2]->ended_at)->toEqual(Carbon::parse('2026-07-16 12:00'))
        ->and($meetingActivities[2]->events->contains($meeting))->toBeTrue();
});

test('fast sequential point events of equal weight each get their own time slice', function () {
    $eventType = new EventType(['id' => 'commit_created', 'weight' => 1]);

    $commit1 = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $commit1->setRelation('eventType', $eventType);

    $commit2 = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'commit_created',
        'ended_at' => Carbon::parse('2026-07-16 10:05'),
    ]);
    $commit2->setRelation('eventType', $eventType);

    $commit3 = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'ended_at' => Carbon::parse('2026-07-16 10:10'),
    ]);
    $commit3->setRelation('eventType', $eventType);

    $activities = (new ActivityProjector)->project(collect([$commit1, $commit2, $commit3]), collect());

    $tic1 = $activities->filter(fn ($a) => $a->ticket_number === 'TIC-1')
        ->sortBy('started_at')->values();
    $tic2 = $activities->filter(fn ($a) => $a->ticket_number === 'TIC-2')
        ->sortBy('started_at')->values();

    expect($activities)
        ->and($tic1)->toHaveCount(2)
        ->and($tic1[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:45'))
        ->and($tic1[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and((int) $tic1[0]->started_at->diffInMinutes($tic1[0]->ended_at))->toBe(15)
        ->and($tic1[1]->started_at)->toEqual(Carbon::parse('2026-07-16 10:05'))
        ->and($tic1[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:10'))
        ->and((int) $tic1[1]->started_at->diffInMinutes($tic1[1]->ended_at))->toBe(5)
        ->and($tic2)->toHaveCount(1)
        ->and($tic2[0]->started_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($tic2[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:05'))
        ->and((int) $tic2[0]->started_at->diffInMinutes($tic2[0]->ended_at))->toBe(5);
});

test('within one customer a high-weight event inside a low-weight event splits the low-weight into two activities', function () {
    $meeting = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $meeting->setRelation('eventType', new EventType(['id' => 'meeting_attended', 'weight' => 99]));
    $commit = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 09:45'),
    ]);
    $commit->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));

    $activities = (new ActivityProjector)->project(collect([$meeting, $commit]), collect());

    $meetingActivities = $activities->filter(fn ($a) => $a->ticket_number === 'TIC-1')->values();
    $commitActivity = $activities->first(fn ($a) => $a->ticket_number === 'TIC-2');
    expect($activities)->toHaveCount(3)
        ->and($meetingActivities)->toHaveCount(2)
        ->and($meetingActivities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($meetingActivities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:30'))
        ->and($meetingActivities[0]->events->contains($meeting))->toBeTrue()
        ->and($commitActivity->started_at)->toEqual(Carbon::parse('2026-07-16 09:30'))
        ->and($commitActivity->ended_at)->toEqual(Carbon::parse('2026-07-16 09:45'))
        ->and($meetingActivities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 09:45'))
        ->and($meetingActivities[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($meetingActivities[1]->events->contains($meeting))->toBeTrue();
});

test('a customerless event is booked like the previous entry of its event sequence', function () {
    $meeting = new Event([
        'user_id' => 1,
        'source_id' => 'google_calendar',
        'external_id' => 'weekly-sync',
        'event_type_id' => 'calendar',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $meeting->setRelation('eventType', new EventType(['id' => 'calendar', 'weight' => 1]));
    $previousBooking = new PreviousSequenceBooking(
        sourceId: 'google_calendar',
        externalId: 'weekly-sync',
        customerId: 1,
        budgetId: 7,
        ticketNumber: 'TIC-1',
        isInternal: true,
        startedAt: Carbon::parse('2026-07-09 10:00'),
    );

    $activities = (new ActivityProjector)->project(collect([$meeting]), collect(), collect([$previousBooking]));

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->customer_id)->toBe(1)
        ->and($activities[0]->budget_id)->toBe(7)
        ->and($activities[0]->ticket_number)->toBe('TIC-1')
        ->and($activities[0]->is_internal)->toBeTrue()
        ->and($meeting->customer_id)->toBeNull();
});

test('an event with a customer of its own ignores a previous sequence entry of another customer', function () {
    $meeting = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'source_id' => 'google_calendar',
        'external_id' => 'weekly-sync',
        'event_type_id' => 'calendar',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $meeting->setRelation('eventType', new EventType(['id' => 'calendar', 'weight' => 1]));
    $previousBooking = new PreviousSequenceBooking(
        sourceId: 'google_calendar',
        externalId: 'weekly-sync',
        customerId: 1,
        budgetId: 7,
        ticketNumber: 'TIC-1',
        isInternal: false,
        startedAt: Carbon::parse('2026-07-09 10:00'),
    );

    $activities = (new ActivityProjector)->project(collect([$meeting]), collect(), collect([$previousBooking]));

    expect($activities[0]->customer_id)->toBe(2)
        ->and($activities[0]->budget_id)->toBeNull()
        ->and($activities[0]->ticket_number)->toBeNull();
});

test('an event takes the budget and ticket it lacks from the previous sequence entry of the same customer', function () {
    $meeting = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'source_id' => 'google_calendar',
        'external_id' => 'weekly-sync',
        'event_type_id' => 'calendar',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $meeting->setRelation('eventType', new EventType(['id' => 'calendar', 'weight' => 1]));
    $previousBooking = new PreviousSequenceBooking(
        sourceId: 'google_calendar',
        externalId: 'weekly-sync',
        customerId: 1,
        budgetId: 7,
        ticketNumber: 'TIC-1',
        isInternal: false,
        startedAt: Carbon::parse('2026-07-09 10:00'),
    );

    $activities = (new ActivityProjector)->project(collect([$meeting]), collect(), collect([$previousBooking]));

    expect($activities[0]->customer_id)->toBe(1)
        ->and($activities[0]->budget_id)->toBe(7)
        ->and($activities[0]->ticket_number)->toBe('TIC-1');
});

test('an event with a ticket of its own keeps it', function () {
    $meeting = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'source_id' => 'google_calendar',
        'external_id' => 'weekly-sync',
        'event_type_id' => 'calendar',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $meeting->setRelation('eventType', new EventType(['id' => 'calendar', 'weight' => 1]));
    $previousBooking = new PreviousSequenceBooking(
        sourceId: 'google_calendar',
        externalId: 'weekly-sync',
        customerId: 1,
        budgetId: 7,
        ticketNumber: 'TIC-1',
        isInternal: false,
        startedAt: Carbon::parse('2026-07-09 10:00'),
    );

    $activities = (new ActivityProjector)->project(collect([$meeting]), collect(), collect([$previousBooking]));

    expect($activities[0]->ticket_number)->toBe('TIC-2');
});

test('a meeting booked like its previous sequence entry chains with adjacent work of that customer', function () {
    $meeting = new Event([
        'user_id' => 1,
        'source_id' => 'google_calendar',
        'external_id' => 'weekly-sync',
        'event_type_id' => 'calendar',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $meeting->setRelation('eventType', new EventType(['id' => 'calendar', 'weight' => 1]));
    $work = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 10:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:50'),
    ]);
    $work->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $previousBooking = new PreviousSequenceBooking(
        sourceId: 'google_calendar',
        externalId: 'weekly-sync',
        customerId: 1,
        budgetId: null,
        ticketNumber: null,
        isInternal: false,
        startedAt: Carbon::parse('2026-07-09 10:00'),
    );

    $activities = (new ActivityProjector)->project(collect([$meeting, $work]), collect(), collect([$previousBooking]));

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->customer_id)->toBe(1)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:50'))
        ->and($activities[0]->events->all())->toBe([$meeting, $work]);
});

test('a commit, a pull request comment and an approval on one ticket become one activity in any input order', function () {
    $commit = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'ended_at' => Carbon::parse('2026-07-16 09:15'),
    ]);
    $commit->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 70]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 09:45'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));

    $fromShuffled = (new ActivityProjector)->project(collect([$approved, $commit, $commented]), collect());
    $fromChronological = (new ActivityProjector)->project(collect([$commit, $commented, $approved]), collect());

    foreach ([$fromShuffled, $fromChronological] as $activities) {
        expect($activities)->toHaveCount(1)
            ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
            ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:45'))
            ->and($activities[0]->events->all())->toEqualCanonicalizing([$commit, $commented, $approved]);
    }
});

test('an activity widened up to an earlier projected activity of the same ticket merges with it', function () {
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));
    $changesRequested = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_changes_requested',
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $changesRequested->setRelation('eventType', new EventType(['id' => 'pr_changes_requested', 'weight' => 50]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));

    $activities = (new ActivityProjector)->project(collect([$approved, $changesRequested, $commented]), collect());

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 08:45'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:40'))
        ->and($activities[0]->events->all())->toEqualCanonicalizing([$commented, $approved, $changesRequested]);
});

test('an entry booked between two activities of the same ticket keeps them apart', function () {
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));
    $changesRequested = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_changes_requested',
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $changesRequested->setRelation('eventType', new EventType(['id' => 'pr_changes_requested', 'weight' => 50]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $entry = new Entry([
        'customer_id' => 1,
        'started_at' => Carbon::parse('2026-07-16 09:20'),
        'ended_at' => Carbon::parse('2026-07-16 09:25'),
    ]);

    $activities = (new ActivityProjector)->project(collect([$approved, $changesRequested, $commented]), collect([$entry]));

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:25'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:40'))
        ->and($activities[0]->events->all())->toEqualCanonicalizing([$commented])
        ->and($activities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 08:45'))
        ->and($activities[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:20'))
        ->and($activities[1]->events->all())->toEqualCanonicalizing([$approved, $changesRequested]);
});

test('a merged pull request joins the review on its ticket', function () {
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 09:15'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));
    $merged = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_merged',
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $merged->setRelation('eventType', new EventType(['id' => 'pr_merged', 'weight' => 70]));

    $activities = (new ActivityProjector)->project(collect([$approved, $merged]), collect());

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:30'))
        ->and($activities[0]->events->all())->toEqualCanonicalizing([$approved, $merged]);
});

test('adjacent events on different tickets stay separate activities', function () {
    $commit = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'ended_at' => Carbon::parse('2026-07-16 09:15'),
    ]);
    $commit->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 70]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));

    $activities = (new ActivityProjector)->project(collect([$commit, $commented]), collect());

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->events->all())->toEqualCanonicalizing([$commented])
        ->and($activities[1]->events->all())->toEqualCanonicalizing([$commit]);
});

test('another ticket worked on in the gap keeps two activities of the same ticket apart', function () {
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));
    $changesRequested = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_changes_requested',
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $changesRequested->setRelation('eventType', new EventType(['id' => 'pr_changes_requested', 'weight' => 50]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $otherTicket = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'branch_created',
        'started_at' => Carbon::parse('2026-07-16 09:20'),
        'ended_at' => Carbon::parse('2026-07-16 09:25'),
    ]);
    $otherTicket->setRelation('eventType', new EventType(['id' => 'branch_created', 'weight' => 10]));

    $activities = (new ActivityProjector)->project(collect([$approved, $changesRequested, $commented, $otherTicket]), collect());

    expect($activities)->toHaveCount(3)
        ->and($activities[0]->events->all())->toEqualCanonicalizing([$otherTicket])
        ->and($activities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 09:25'))
        ->and($activities[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:40'))
        ->and($activities[1]->events->all())->toEqualCanonicalizing([$commented])
        ->and($activities[2]->started_at)->toEqual(Carbon::parse('2026-07-16 08:45'))
        ->and($activities[2]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:20'))
        ->and($activities[2]->events->all())->toEqualCanonicalizing([$approved, $changesRequested]);
});

test('a new activity next to an activity of the same ticket merges with it', function () {
    $first = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'branch_created',
        'ended_at' => Carbon::parse('2026-07-16 09:10'),
    ]);
    $first->setRelation('eventType', new EventType(['id' => 'branch_created', 'weight' => 10]));
    $otherTicket = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'prompt_submitted',
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $otherTicket->setRelation('eventType', new EventType(['id' => 'prompt_submitted', 'weight' => 20]));
    $commit = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $commit->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 30]));

    $activities = (new ActivityProjector)->project(collect([$first, $otherTicket, $commit]), collect());

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 08:55'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:20'))
        ->and($activities[0]->events->all())->toEqualCanonicalizing([$first, $commit])
        ->and($activities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 08:45'))
        ->and($activities[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 08:55'))
        ->and($activities[1]->events->all())->toEqualCanonicalizing([$otherTicket]);
});

test('merging the parts of a split event lists each event once', function () {
    $otherTicket = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'branch_created',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $otherTicket->setRelation('eventType', new EventType(['id' => 'branch_created', 'weight' => 10]));
    $work = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:55'),
        'ended_at' => Carbon::parse('2026-07-16 10:40'),
    ]);
    $work->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $long = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 12:00'),
    ]);
    $long->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 100]));

    $activities = (new ActivityProjector)->project(collect([$otherTicket, $work, $long]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-2 10:00-10:30', 'TIC-1 09:00-10:00', 'TIC-1 10:30-12:00'])
        ->and($activities[1]->events->all())->toBe([$work, $long])
        ->and($activities[2]->events->all())->toBe([$work, $long]);
});

test('a booked entry within the span of a joining event keeps the time on either side apart', function () {
    $work = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:55'),
        'ended_at' => Carbon::parse('2026-07-16 10:40'),
    ]);
    $work->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $long = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 12:00'),
    ]);
    $long->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 100]));
    $entry = new Entry([
        'customer_id' => 1,
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);

    $activities = (new ActivityProjector)->project(collect([$work, $long]), collect([$entry]));

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($activities[0]->events->all())->toBe([$work, $long])
        ->and($activities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 10:30'))
        ->and($activities[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 12:00'))
        ->and($activities[1]->events->all())->toBe([$work, $long]);
});

test('a Claude Code session for one customer and a review for another customer both keep their full time', function () {
    $session = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'prompt_submitted',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 11:00'),
    ]);
    $session->setRelation('eventType', new EventType(['id' => 'prompt_submitted', 'weight' => 20]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));

    $activities = (new ActivityProjector)->project(collect([$session, $commented, $approved]), collect());

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 11:00'))
        ->and($activities[0]->events->all())->toBe([$session])
        ->and($activities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 09:25'))
        ->and($activities[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($activities[1]->events->all())->toBe([$commented, $approved]);
});

test('a booked entry only claims time from activities of its own customer', function () {
    $session = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'prompt_submitted',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 11:00'),
    ]);
    $session->setRelation('eventType', new EventType(['id' => 'prompt_submitted', 'weight' => 20]));
    $review = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $review->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $otherTicket = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-3',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $otherTicket->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 10]));
    $entry = new Entry([
        'customer_id' => 1,
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:15'),
    ]);

    $activities = (new ActivityProjector)->project(collect([$session, $review, $otherTicket]), collect([$entry]));

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-3 09:30-10:00', 'TIC-3 10:15-10:30', 'TIC-1 09:00-09:30', 'TIC-1 10:30-11:00', 'TIC-2 09:30-10:30']);
});

test('work for another customer in between does not interrupt the chain of a ticket', function () {
    $commit = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $commit->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 10]));
    $otherCustomer = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'ticket_number' => 'TIC-9',
        'event_type_id' => 'prompt_submitted',
        'started_at' => Carbon::parse('2026-07-16 09:20'),
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $otherCustomer->setRelation('eventType', new EventType(['id' => 'prompt_submitted', 'weight' => 15]));
    $review = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:35'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $review->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 20]));

    $activities = (new ActivityProjector)->project(collect([$commit, $otherCustomer, $review]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 09:00-10:00', 'TIC-9 09:20-09:40']);
});

test('work for another customer in the gap does not keep two activities of the same ticket apart', function () {
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));
    $changesRequested = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_changes_requested',
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $changesRequested->setRelation('eventType', new EventType(['id' => 'pr_changes_requested', 'weight' => 50]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $otherCustomer = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'ticket_number' => 'TIC-9',
        'event_type_id' => 'branch_created',
        'started_at' => Carbon::parse('2026-07-16 09:21'),
        'ended_at' => Carbon::parse('2026-07-16 09:24'),
    ]);
    $otherCustomer->setRelation('eventType', new EventType(['id' => 'branch_created', 'weight' => 1]));

    $activities = (new ActivityProjector)->project(collect([$approved, $changesRequested, $commented, $otherCustomer]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-9 09:20-09:25', 'TIC-1 08:45-09:40']);
});

test('a ticketless event joins the activity of its customer while work for another customer runs alongside', function () {
    $session = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'prompt_submitted',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $session->setRelation('eventType', new EventType(['id' => 'prompt_submitted', 'weight' => 20]));
    $otherCustomer = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'ticket_number' => 'TIC-9',
        'event_type_id' => 'prompt_submitted',
        'started_at' => Carbon::parse('2026-07-16 09:20'),
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $otherCustomer->setRelation('eventType', new EventType(['id' => 'prompt_submitted', 'weight' => 20]));
    $meeting = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'meeting_attended',
        'started_at' => Carbon::parse('2026-07-16 09:35'),
        'ended_at' => Carbon::parse('2026-07-16 09:50'),
    ]);
    $meeting->setRelation('eventType', new EventType(['id' => 'meeting_attended', 'weight' => 75]));

    $activities = (new ActivityProjector)->project(collect([$session, $otherCustomer, $meeting]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 09:00-09:50', 'TIC-9 09:20-09:40']);
});

test('a booked entry for another customer in the gap does not keep two activities of the same ticket apart', function () {
    $approved = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_approved',
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $approved->setRelation('eventType', new EventType(['id' => 'pr_approved', 'weight' => 50]));
    $changesRequested = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_changes_requested',
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $changesRequested->setRelation('eventType', new EventType(['id' => 'pr_changes_requested', 'weight' => 50]));
    $commented = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'pr_commented',
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $commented->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 40]));
    $entry = new Entry([
        'customer_id' => 2,
        'started_at' => Carbon::parse('2026-07-16 09:21'),
        'ended_at' => Carbon::parse('2026-07-16 09:24'),
    ]);

    $activities = (new ActivityProjector)->project(collect([$approved, $changesRequested, $commented]), collect([$entry]));

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 08:45-09:40']);
});

test('planned work only fills the gaps observed work of any customer leaves', function () {
    $observedType = new EventType(['id' => 'browser_focus', 'weight' => 100]);
    $ownCustomer = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:10'),
        'ended_at' => Carbon::parse('2026-07-16 09:25'),
    ]);
    $ownCustomer->setRelation('eventType', $observedType);
    $otherCustomer = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:40'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $otherCustomer->setRelation('eventType', $observedType);
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));

    $activities = (new ActivityProjector)->project(collect([$planned, $ownCustomer, $otherCustomer]), collect());

    $periods = $activities->sortBy('started_at')->values()
        ->map(fn ($activity) => [$activity->ticket_number, $activity->customer_id, $activity->started_at->format('H:i'), $activity->ended_at->format('H:i')]);
    expect($periods->all())->toBe([
        ['TIC-1', 1, '09:00', '09:10'],
        ['TIC-2', 1, '09:10', '09:25'],
        ['TIC-1', 1, '09:25', '09:40'],
        [null, 2, '09:40', '10:00'],
    ]);
});

test('planned work does not get time that is booked for another customer', function () {
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));
    $entry = new Entry([
        'customer_id' => 2,
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);

    $activities = (new ActivityProjector)->project(collect([$planned]), collect([$entry]));

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:30'));
});

test('two plans of different customers at the same time both stay', function () {
    $planForX = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $planForX->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));
    $planForY = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:30'),
    ]);
    $planForY->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));

    $activities = (new ActivityProjector)->project(collect([$planForX, $planForY]), collect());

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:00'))
        ->and($activities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 09:30'))
        ->and($activities[1]->ended_at)->toEqual(Carbon::parse('2026-07-16 10:30'));
});

test('planned work next to observed work of the same customer does not extend it', function () {
    $observed = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:15'),
    ]);
    $observed->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 100]));
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));

    $activities = (new ActivityProjector)->project(collect([$observed, $planned]), collect());

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->events->all())->toBe([$observed])
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:15'))
        ->and($activities[1]->events->all())->toBe([$planned])
        ->and($activities[1]->started_at)->toEqual(Carbon::parse('2026-07-16 09:15'));
});

test('a planned meeting gets no time once its call was attended', function () {
    $plannedType = new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]);
    $call = new Event([
        'user_id' => 1,
        'event_type_id' => 'meeting_attended',
        'external_id' => 'abc-defg-hij',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:15'),
    ]);
    $call->setRelation('eventType', new EventType(['id' => 'meeting_attended', 'weight' => 60]));
    $attended = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'calendar_event_started',
        'meta_data' => ['meetingCode' => 'abc-defg-hij'],
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $attended->setRelation('eventType', $plannedType);
    $laterWithSameCode = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'calendar_event_started',
        'meta_data' => ['meetingCode' => 'abc-defg-hij'],
        'started_at' => Carbon::parse('2026-07-16 14:00'),
        'ended_at' => Carbon::parse('2026-07-16 14:30'),
    ]);
    $laterWithSameCode->setRelation('eventType', $plannedType);

    $activities = (new ActivityProjector)->project(collect([$call, $attended, $laterWithSameCode]), collect());

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->events->all())->toBe([$call])
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:15'))
        ->and($activities[1]->events->all())->toBe([$laterWithSameCode]);
});

test('observed work without a ticket takes the ticket of the plan of its customer it lies in', function () {
    $observed = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:10'),
        'ended_at' => Carbon::parse('2026-07-16 09:25'),
    ]);
    $observed->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 100]));
    $planned = new Event([
        'user_id' => 1,
        'source_id' => 'google_calendar',
        'external_id' => 'weekly',
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));
    $previousBooking = new PreviousSequenceBooking(
        sourceId: 'google_calendar',
        externalId: 'weekly',
        customerId: 1,
        budgetId: null,
        ticketNumber: 'TIC-1',
        isInternal: false,
        startedAt: Carbon::parse('2026-07-09 09:00'),
    );

    $activities = (new ActivityProjector)->project(collect([$observed, $planned]), collect(), collect([$previousBooking]));

    expect($activities[0]->events->all())->toBe([$observed])
        ->and($activities[0]->ticket_number)->toBe('TIC-1')
        ->and($observed->ticket_number)->toBeNull();
});

test('observed work keeps its ticket unknown when the plan is for another customer or budget or covers only part of it', function (array $attributes) {
    $observed = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'budget_id' => 1,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:10'),
        'ended_at' => Carbon::parse('2026-07-16 09:25'),
        ...$attributes,
    ]);
    $observed->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 100]));
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'budget_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));

    $activities = (new ActivityProjector)->project(collect([$observed, $planned]), collect());

    expect($activities[0]->events->all())->toBe([$observed])
        ->and($activities[0]->ticket_number)->toBeNull();
})->with([
    'another customer' => [['customer_id' => 2]],
    'no customer' => [['customer_id' => null]],
    'another budget' => [['budget_id' => 2]],
    'mostly after the plan' => [['started_at' => '2026-07-16 09:50', 'ended_at' => '2026-07-16 10:30']],
]);

test('the ticket of the plan observed work lies in goes before the ticket of adjacent work', function () {
    $browserType = new EventType(['id' => 'browser_focus', 'weight' => 100]);
    $adjacent = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 08:40'),
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $adjacent->setRelation('eventType', $browserType);
    $duringPlan = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $duringPlan->setRelation('eventType', $browserType);
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));

    $activities = (new ActivityProjector)->project(collect([$adjacent, $duringPlan, $planned]), collect());

    expect($activities[0]->events->all())->toBe([$adjacent])
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($activities[1]->events->all())->toBe([$duringPlan])
        ->and($activities[1]->ticket_number)->toBe('TIC-1');
});

test('5 minutes or less left of a plan by observed work is not proposed', function () {
    $observed = new Event([
        'user_id' => 1,
        'customer_id' => 2,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 10:05'),
        'ended_at' => Carbon::parse('2026-07-16 10:55'),
    ]);
    $observed->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 100]));
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 11:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));

    $activities = (new ActivityProjector)->project(collect([$observed, $planned]), collect());

    expect($activities->map(fn ($activity) => [$activity->customer_id, $activity->started_at->format('H:i'), $activity->ended_at->format('H:i')])->all())
        ->toBe([[2, '10:05', '10:55']]);
});

test('events tied on weight and start produce the same activities in any input order', function () {
    $makeEvents = function () {
        $eventType = new EventType(['id' => 'commit_created', 'weight' => 30]);
        $events = [];
        foreach ([['13:30', 'TIC-3'], ['13:20', 'TIC-4'], ['13:20', 'TIC-5']] as $index => [$end, $ticket]) {
            $event = new Event([
                'user_id' => 1,
                'customer_id' => 1,
                'ticket_number' => $ticket,
                'event_type_id' => 'commit_created',
                'started_at' => Carbon::parse('2026-07-16 13:00'),
                'ended_at' => Carbon::parse("2026-07-16 $end"),
            ]);
            $event->id = $index + 1;
            $event->setRelation('eventType', $eventType);
            $events[] = $event;
        }

        return $events;
    };

    $inOrder = (new ActivityProjector)->project(collect($makeEvents()), collect());
    $reversed = (new ActivityProjector)->project(collect(array_reverse($makeEvents())), collect());

    $signature = fn ($activities) => $activities
        ->map(fn ($activity) => $activity->ticket_number.'|'.$activity->started_at->format('H:i').'|'.$activity->ended_at->format('H:i').'|'.$activity->events->pluck('id')->sort()->implode(','))
        ->sort()->values()->all();
    expect($signature($reversed))->toBe($signature($inOrder))
        ->and($signature($inOrder))->toBe(['TIC-3|13:20|13:30|1', 'TIC-4|13:00|13:20|2,3']);
});

test('a ticketless event joins the nearest activity of its customer, not the one projected last', function () {
    $nearest = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:10'),
    ]);
    $nearest->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $earlier = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 08:40'),
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $earlier->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 2]));
    $ticketless = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => null,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:14'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $ticketless->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 3]));

    $activities = (new ActivityProjector)->project(collect([$nearest, $earlier, $ticketless]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 09:00-09:30', 'TIC-2 08:40-09:00'])
        ->and($activities[0]->events->all())->toBe([$nearest, $ticketless]);
});

test('a ticketless event without preceding work joins the nearest following activity of its customer', function () {
    $later = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:20'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $later->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $nearest = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:10'),
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $nearest->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 2]));
    $ticketless = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => null,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:10'),
    ]);
    $ticketless->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 3]));

    $activities = (new ActivityProjector)->project(collect([$later, $nearest, $ticketless]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 09:20-09:30', 'TIC-2 09:00-09:20'])
        ->and($activities[1]->events->all())->toBe([$nearest, $ticketless]);
});

test('a fully covered event is kept as evidence on the covering activity of its own ticket', function () {
    $otherTicket = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'branch_created',
        'started_at' => Carbon::parse('2026-07-16 09:20'),
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $otherTicket->setRelation('eventType', new EventType(['id' => 'branch_created', 'weight' => 1]));
    $thirdTicket = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-3',
        'event_type_id' => 'branch_created',
        'started_at' => Carbon::parse('2026-07-16 09:40'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $thirdTicket->setRelation('eventType', new EventType(['id' => 'branch_created', 'weight' => 1]));
    $ownTicket = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $ownTicket->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 2]));
    $covered = new Event([
        'user_id' => 1,
        'customer_id' => 1,
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:10'),
        'ended_at' => Carbon::parse('2026-07-16 09:45'),
    ]);
    $covered->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 50]));

    $activities = (new ActivityProjector)->project(collect([$otherTicket, $thirdTicket, $ownTicket, $covered]), collect());

    expect($activities)->toHaveCount(3)
        ->and($activities[0]->events->all())->toBe([$otherTicket])
        ->and($activities[1]->events->all())->toBe([$thirdTicket])
        ->and($activities[2]->ticket_number)->toBe('TIC-2')
        ->and($activities[2]->events->all())->toBe([$ownTicket, $covered]);
});

test('events tied on weight and start produce the same activities in any input order', function () {
    $makeEvents = function () {
        $eventType = new EventType(['id' => 'commit_created', 'weight' => 30]);
        $events = [];
        foreach ([['13:30', 'TIC-3'], ['13:20', 'TIC-4'], ['13:20', 'TIC-5']] as $index => [$end, $ticket]) {
            $event = new Event([
                'user_id' => 1,
                'customer_id' => 'customerX',
                'ticket_number' => $ticket,
                'event_type_id' => 'commit_created',
                'started_at' => Carbon::parse('2026-07-16 13:00'),
                'ended_at' => Carbon::parse("2026-07-16 $end"),
            ]);
            $event->id = $index + 1;
            $event->setRelation('eventType', $eventType);
            $events[] = $event;
        }

        return $events;
    };

    $inOrder = (new ActivityProjector)->project(collect($makeEvents()), collect());
    $reversed = (new ActivityProjector)->project(collect(array_reverse($makeEvents())), collect());

    $signature = fn ($activities) => $activities
        ->map(fn ($activity) => $activity->ticket_number.'|'.$activity->started_at->format('H:i').'|'.$activity->ended_at->format('H:i').'|'.$activity->events->pluck('id')->sort()->implode(','))
        ->sort()->values()->all();
    expect($signature($reversed))->toBe($signature($inOrder))
        ->and($signature($inOrder))->toBe(['TIC-3|13:20|13:30|1', 'TIC-4|13:00|13:20|2,3']);
});

test('a ticketless event joins the nearest activity of its customer, not the one projected last', function () {
    $nearest = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:10'),
    ]);
    $nearest->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $earlier = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 08:40'),
        'ended_at' => Carbon::parse('2026-07-16 09:00'),
    ]);
    $earlier->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 2]));
    $ticketless = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => null,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:14'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $ticketless->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 3]));

    $activities = (new ActivityProjector)->project(collect([$nearest, $earlier, $ticketless]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 09:00-09:30', 'TIC-2 08:40-09:00'])
        ->and($activities[0]->events->all())->toBe([$nearest, $ticketless]);
});

test('a ticketless event without preceding work joins the nearest following activity of its customer', function () {
    $later = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:20'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $later->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 1]));
    $nearest = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:10'),
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $nearest->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 2]));
    $ticketless = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => null,
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:10'),
    ]);
    $ticketless->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 3]));

    $activities = (new ActivityProjector)->project(collect([$later, $nearest, $ticketless]), collect());

    $periods = $activities
        ->map(fn ($activity) => $activity->ticket_number.' '.$activity->started_at->format('H:i').'-'.$activity->ended_at->format('H:i'))
        ->all();
    expect($periods)->toBe(['TIC-1 09:20-09:30', 'TIC-2 09:00-09:20'])
        ->and($activities[1]->events->all())->toBe([$nearest, $ticketless]);
});

test('a fully covered event is kept as evidence on the covering activity of its own ticket', function () {
    $otherTicket = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'branch_created',
        'started_at' => Carbon::parse('2026-07-16 09:20'),
        'ended_at' => Carbon::parse('2026-07-16 09:40'),
    ]);
    $otherTicket->setRelation('eventType', new EventType(['id' => 'branch_created', 'weight' => 1]));
    $thirdTicket = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-3',
        'event_type_id' => 'branch_created',
        'started_at' => Carbon::parse('2026-07-16 09:40'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $thirdTicket->setRelation('eventType', new EventType(['id' => 'branch_created', 'weight' => 1]));
    $ownTicket = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'commit_created',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:20'),
    ]);
    $ownTicket->setRelation('eventType', new EventType(['id' => 'commit_created', 'weight' => 2]));
    $covered = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'pr_commented',
        'started_at' => Carbon::parse('2026-07-16 09:10'),
        'ended_at' => Carbon::parse('2026-07-16 09:45'),
    ]);
    $covered->setRelation('eventType', new EventType(['id' => 'pr_commented', 'weight' => 50]));

    $activities = (new ActivityProjector)->project(collect([$otherTicket, $thirdTicket, $ownTicket, $covered]), collect());

    expect($activities)->toHaveCount(3)
        ->and($activities[0]->events->all())->toBe([$otherTicket])
        ->and($activities[1]->events->all())->toBe([$thirdTicket])
        ->and($activities[2]->ticket_number)->toBe('TIC-2')
        ->and($activities[2]->events->all())->toBe([$ownTicket, $covered]);
});
