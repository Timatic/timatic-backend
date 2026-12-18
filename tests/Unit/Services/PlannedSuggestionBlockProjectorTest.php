<?php

use App\DataTransferObjects\PreviousSequenceBooking;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventType;
use App\Services\ActivityProjector;
use App\Services\PlannedSuggestionBlockProjector;
use Carbon\Carbon;

test('planned work only fills the gaps observed work of any customer leaves', function () {
    $observedType = new EventType(['id' => 'browser_focus', 'weight' => 100]);
    $ownCustomer = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-2',
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:10'),
        'ended_at' => Carbon::parse('2026-07-16 09:25'),
    ]);
    $ownCustomer->setRelation('eventType', $observedType);
    $otherCustomer = new Event([
        'user_id' => 1,
        'customer_id' => 'customerY',
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:40'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $otherCustomer->setRelation('eventType', $observedType);
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));

    $blocks = (new PlannedSuggestionBlockProjector)->project(
        collect([$planned]),
        collect([$ownCustomer, $otherCustomer]),
        (new ActivityProjector)->project(collect([$planned, $ownCustomer, $otherCustomer])),
        collect(),
    );

    $periods = $blocks
        ->map(fn ($block) => [$block->ticket_number, $block->customer_id, $block->started_at->format('H:i'), $block->ended_at->format('H:i')]);
    expect($periods->all())->toBe([
        ['TIC-1', 'customerX', '09:00', '09:10'],
        ['TIC-1', 'customerX', '09:25', '09:40'],
    ]);
});

test('planned work does not get time that is booked for another customer', function () {
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));
    $entry = new Entry([
        'customer_id' => 'customerY',
        'started_at' => Carbon::parse('2026-07-16 09:30'),
        'ended_at' => Carbon::parse('2026-07-16 10:00'),
    ]);

    $blocks = (new PlannedSuggestionBlockProjector)->project(
        collect([$planned]),
        collect(),
        collect(),
        collect([$entry]),
    );

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:00'))
        ->and($blocks[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:30'));
});

test('planned work next to observed work of the same customer does not extend it', function () {
    $observed = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:15'),
    ]);
    $observed->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 100]));
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));

    $activities = (new ActivityProjector)->project(collect([$observed, $planned]));
    $blocks = (new PlannedSuggestionBlockProjector)->project(
        collect([$planned]),
        collect([$observed]),
        $activities,
        collect(),
    );

    expect($activities)->toHaveCount(1)
        ->and($activities[0]->events->all())->toBe([$observed])
        ->and($activities[0]->ended_at)->toEqual(Carbon::parse('2026-07-16 09:15'))
        ->and($blocks)->toHaveCount(1)
        ->and($blocks[0]->events->all())->toBe([$planned])
        ->and($blocks[0]->started_at)->toEqual(Carbon::parse('2026-07-16 09:15'));
});

test('a planned meeting claims no time once its call was attended', function () {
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
        'customer_id' => 'customerX',
        'event_type_id' => 'calendar_event_started',
        'meta_data' => ['meetingCode' => 'abc-defg-hij'],
        'started_at' => Carbon::parse('2026-07-16 09:00'),
        'ended_at' => Carbon::parse('2026-07-16 09:30'),
    ]);
    $attended->setRelation('eventType', $plannedType);
    $laterWithSameCode = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'event_type_id' => 'calendar_event_started',
        'meta_data' => ['meetingCode' => 'abc-defg-hij'],
        'started_at' => Carbon::parse('2026-07-16 14:00'),
        'ended_at' => Carbon::parse('2026-07-16 14:30'),
    ]);
    $laterWithSameCode->setRelation('eventType', $plannedType);

    $blocks = (new PlannedSuggestionBlockProjector)->project(
        collect([$attended, $laterWithSameCode]),
        collect([$call]),
        (new ActivityProjector)->project(collect([$call, $attended, $laterWithSameCode])),
        collect(),
    );

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]->events->all())->toBe([$laterWithSameCode]);
});

test('5 minutes or less left of a plan by observed work is not proposed', function () {
    $observed = new Event([
        'user_id' => 1,
        'customer_id' => 'customerY',
        'event_type_id' => 'browser_focus',
        'started_at' => Carbon::parse('2026-07-16 10:05'),
        'ended_at' => Carbon::parse('2026-07-16 10:55'),
    ]);
    $observed->setRelation('eventType', new EventType(['id' => 'browser_focus', 'weight' => 100]));
    $planned = new Event([
        'user_id' => 1,
        'customer_id' => 'customerX',
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 11:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));

    $blocks = (new PlannedSuggestionBlockProjector)->project(
        collect([$planned]),
        collect([$observed]),
        (new ActivityProjector)->project(collect([$observed, $planned])),
        collect(),
    );

    expect($blocks)->toBeEmpty();
});

test('a plan with a customer of its own ignores a previous sequence entry of another customer', function () {
    $planned = new Event([
        'user_id' => 1,
        'source_id' => 'calendar',
        'external_id' => 'weekly-sync',
        'customer_id' => 'customerX',
        'event_type_id' => 'calendar_event_started',
        'started_at' => Carbon::parse('2026-07-16 10:00'),
        'ended_at' => Carbon::parse('2026-07-16 11:00'),
    ]);
    $planned->setRelation('eventType', new EventType(['id' => 'calendar_event_started', 'weight' => 75, 'is_planned' => true]));
    $bookingOfOtherCustomer = new PreviousSequenceBooking(
        sourceId: 'calendar',
        externalId: 'weekly-sync',
        customerId: 'customerY',
        budgetId: 7,
        ticketNumber: 'TIC-1',
        isInternal: true,
        startedAt: Carbon::parse('2026-07-09 10:00'),
    );

    $blocks = (new PlannedSuggestionBlockProjector)->project(
        collect([$planned]),
        collect(),
        collect(),
        collect(),
        collect([$bookingOfOtherCustomer]),
    );

    expect($blocks->sole()->only(['customer_id', 'budget_id', 'ticket_number']))->toBe([
        'customer_id' => 'customerX',
        'budget_id' => null,
        'ticket_number' => null,
    ]);
});
