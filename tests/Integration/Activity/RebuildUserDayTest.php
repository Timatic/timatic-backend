<?php

use App\Events\EventCreated;
use App\Jobs\RebuildUserDay;
use App\Models\Activity;
use App\Models\Budget;
use App\Models\Customer;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Source;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('rebuilding a day projects activities and suggestions from its events', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class]);
    $user = User::factory()->create();
    $event = Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);

    RebuildUserDay::dispatchSync($user->id, '2026-07-16');

    $activity = Activity::sole();
    $suggestion = EntrySuggestion::sole();
    expect($activity->started_at->toDateTimeString())->toBe('2026-07-16 09:00:00')
        ->and($activity->ended_at->toDateTimeString())->toBe('2026-07-16 09:30:00')
        ->and($activity->customer_id)->toBe(1)
        ->and($activity->entry_suggestion_id)->toBe($suggestion->id)
        ->and($suggestion->customer_id)->toBe(1)
        ->and($suggestion->date)->toBe('2026-07-16')
        ->and($event->fresh()->activities->pluck('id')->all())->toBe([$activity->id]);
});

test('rebuilding replaces the previous activities and force-deletes open suggestions of the day', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class]);
    $user = User::factory()->create();
    $staleSuggestion = EntrySuggestion::factory()->create([
        'user_id' => $user->id,
        'date' => '2026-07-16',
    ]);
    $staleActivity = Activity::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $staleSuggestion->id,
        'started_at' => Carbon::parse('2026-07-16 08:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 08:30', 'Europe/Amsterdam'),
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);

    RebuildUserDay::dispatchSync($user->id, '2026-07-16');

    expect(Activity::query()->whereKey($staleActivity->id)->exists())->toBeFalse()
        ->and(EntrySuggestion::withTrashed()->whereKey($staleSuggestion->id)->exists())->toBeFalse()
        ->and(EntrySuggestion::count())->toBe(1)
        ->and(Activity::count())->toBe(1);
});

test('a dismissed suggestion suppresses its group but the activity is still saved', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class]);
    $user = User::factory()->create();
    $dismissed = EntrySuggestion::factory()->create([
        'user_id' => $user->id,
        'date' => '2026-07-16',
        'customer_id' => 1,
        'budget_id' => null,
        'ticket_number' => 'TIC-1',
        'is_internal' => null,
        'deleted_at' => now(),
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => 1,
        'ticket_number' => 'TIC-1',
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);

    RebuildUserDay::dispatchSync($user->id, '2026-07-16');

    expect(EntrySuggestion::count())->toBe(0)
        ->and(EntrySuggestion::withTrashed()->whereKey($dismissed->id)->exists())->toBeTrue()
        ->and(Activity::sole()->entry_suggestion_id)->toBeNull();
});

test('an entry blocks its period and entry-backed suggestions and their activities survive the rebuild', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class]);
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    $acceptedSuggestion = EntrySuggestion::factory()->create([
        'user_id' => $user->id,
        'date' => '2026-07-16',
    ]);
    Entry::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $acceptedSuggestion->id,
        'customer_id' => $customer->id,
        'started_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 11:00', 'Europe/Amsterdam'),
    ]);
    $acceptedActivity = Activity::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $acceptedSuggestion->id,
        'started_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 11:00', 'Europe/Amsterdam'),
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => $customer->id,
        'ticket_number' => 'TIC-1',
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:30', 'Europe/Amsterdam'),
    ]);

    RebuildUserDay::dispatchSync($user->id, '2026-07-16');

    $activity = Activity::query()->whereKeyNot($acceptedActivity->id)->sole();
    expect($activity->started_at->toDateTimeString())->toBe('2026-07-16 09:30:00')
        ->and($activity->ended_at->toDateTimeString())->toBe('2026-07-16 10:00:00')
        ->and(EntrySuggestion::query()->whereKey($acceptedSuggestion->id)->exists())->toBeTrue()
        ->and(Activity::query()->whereKey($acceptedActivity->id)->exists())->toBeTrue();
});

test('the unique id combines user and date', function () {
    expect((new RebuildUserDay(1, '2026-07-16'))->uniqueId())->toBe('1:2026-07-16');
});

test('a customerless event takes customer, budget and ticket from the entry booked on the previous event of its sequence', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class]);
    $user = User::factory()->create();
    $source = Source::factory()->create();
    $budget = Budget::factory()->create();
    $eventTypeId = EventType::factory()->create(['weight' => 1])->id;
    $previousMeeting = Event::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'external_id' => 'weekly-sync',
        'customer_id' => null,
        'ticket_id' => null,
        'ticket_number' => null,
        'event_type_id' => $eventTypeId,
        'started_at' => Carbon::parse('2026-07-09 10:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-09 10:30', 'Europe/Amsterdam'),
    ]);
    $usedSuggestion = EntrySuggestion::factory()->create(['user_id' => $user->id, 'date' => '2026-07-09']);
    Activity::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $usedSuggestion->id,
        'started_at' => $previousMeeting->started_at,
        'ended_at' => $previousMeeting->ended_at,
    ])->events()->attach($previousMeeting);
    $usedSuggestion->delete();
    Entry::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $usedSuggestion->id,
        'customer_id' => $budget->customer_id,
        'budget_id' => $budget->id,
        'ticket_number' => 'TIC-1',
        'is_internal' => false,
        'started_at' => $previousMeeting->started_at,
        'ended_at' => $previousMeeting->ended_at,
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'external_id' => 'weekly-sync',
        'customer_id' => null,
        'ticket_id' => null,
        'ticket_number' => null,
        'event_type_id' => $eventTypeId,
        'started_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:30', 'Europe/Amsterdam'),
    ]);

    RebuildUserDay::dispatchSync($user->id, '2026-07-16');

    $suggestion = EntrySuggestion::query()->where('date', '2026-07-16')->sole();
    expect($suggestion->customer_id)->toBe($budget->customer_id)
        ->and($suggestion->budget_id)->toBe($budget->id)
        ->and($suggestion->ticket_number)->toBe('TIC-1')
        ->and($suggestion->is_internal)->toBeFalse();
});

test('a dismissed suggestion for the customer learned from the event sequence stays dismissed', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class]);
    $user = User::factory()->create();
    $source = Source::factory()->create();
    $budget = Budget::factory()->create();
    $eventTypeId = EventType::factory()->create(['weight' => 1])->id;
    $previousMeeting = Event::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'external_id' => 'weekly-sync',
        'customer_id' => null,
        'ticket_id' => null,
        'ticket_number' => null,
        'event_type_id' => $eventTypeId,
        'started_at' => Carbon::parse('2026-07-09 10:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-09 10:30', 'Europe/Amsterdam'),
    ]);
    $usedSuggestion = EntrySuggestion::factory()->create(['user_id' => $user->id, 'date' => '2026-07-09']);
    Activity::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $usedSuggestion->id,
        'started_at' => $previousMeeting->started_at,
        'ended_at' => $previousMeeting->ended_at,
    ])->events()->attach($previousMeeting);
    $usedSuggestion->delete();
    Entry::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $usedSuggestion->id,
        'customer_id' => $budget->customer_id,
        'budget_id' => $budget->id,
        'ticket_number' => null,
        'is_internal' => false,
        'started_at' => $previousMeeting->started_at,
        'ended_at' => $previousMeeting->ended_at,
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'external_id' => 'weekly-sync',
        'customer_id' => null,
        'ticket_id' => null,
        'ticket_number' => null,
        'event_type_id' => $eventTypeId,
        'started_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:30', 'Europe/Amsterdam'),
    ]);
    EntrySuggestion::factory()->create([
        'user_id' => $user->id,
        'date' => '2026-07-16',
        'customer_id' => $budget->customer_id,
        'budget_id' => $budget->id,
        'ticket_number' => null,
        'is_internal' => false,
        'deleted_at' => now(),
    ]);

    RebuildUserDay::dispatchSync($user->id, '2026-07-16');

    expect(EntrySuggestion::query()->where('date', '2026-07-16')->exists())->toBeFalse()
        ->and((int) Activity::query()->where('started_at', '>=', '2026-07-16')->sole()->customer_id)->toBe($budget->customer_id);
});

test('work without a customer that was booked on a customer is not proposed again', function (string $eventStart, string $entryEnd) {
    Illuminate\Support\Facades\Event::fake([EventCreated::class]);
    $user = User::factory()->create();
    Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => null,
        'external_id' => null,
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse("2026-07-16 $eventStart", 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);
    RebuildUserDay::dispatchSync($user->id, '2026-07-16');
    $bookedSuggestion = EntrySuggestion::sole();
    Entry::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $bookedSuggestion->id,
        'customer_id' => Customer::factory()->create()->id,
        'started_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam')->setTimeFromTimeString($eventStart),
        'ended_at' => Carbon::parse("2026-07-16 $entryEnd", 'Europe/Amsterdam'),
    ]);

    RebuildUserDay::dispatchSync($user->id, '2026-07-16');

    expect(EntrySuggestion::query()->pluck('id')->all())->toBe([$bookedSuggestion->id])
        ->and(Activity::query()->pluck('entry_suggestion_id')->all())->toBe([$bookedSuggestion->id]);
})->with([
    'an event with a duration' => ['09:00', '09:30'],
    'an event without duration' => ['09:30', '09:35'],
]);

test('what a suggestion booked on other times leaves of its events is not proposed again', function (bool $isPlanned) {
    Illuminate\Support\Facades\Event::fake([EventCreated::class]);
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => $customer->id,
        'ticket_number' => 'TIC-1',
        'event_type_id' => EventType::factory()->create(['weight' => 1, 'is_planned' => $isPlanned])->id,
        'started_at' => Carbon::parse('2026-07-16 08:58', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 12:00', 'Europe/Amsterdam'),
    ]);
    RebuildUserDay::dispatchSync($user->id, '2026-07-16');
    $bookedSuggestion = EntrySuggestion::sole();
    Entry::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $bookedSuggestion->id,
        'customer_id' => $customer->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
    ]);

    RebuildUserDay::dispatchSync($user->id, '2026-07-16');

    expect(EntrySuggestion::query()->pluck('id')->all())->toBe([$bookedSuggestion->id])
        ->and(Activity::query()->pluck('entry_suggestion_id')->all())->toBe([$bookedSuggestion->id]);
})->with([
    'observed work' => [false],
    'a calendar item' => [true],
]);

test('an event that arrives after the work next to it was booked becomes an activity of its own', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class]);
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    $eventType = EventType::factory()->create(['weight' => 1]);
    $bookedEvent = Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => $customer->id,
        'ticket_number' => 'TIC-1',
        'event_type_id' => $eventType->id,
        'started_at' => Carbon::parse('2026-07-16 08:58', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:02', 'Europe/Amsterdam'),
    ]);
    RebuildUserDay::dispatchSync($user->id, '2026-07-16');
    $bookedActivity = Activity::sole();
    Entry::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $bookedActivity->entry_suggestion_id,
        'customer_id' => $customer->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
    ]);
    $laterEvent = Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => $customer->id,
        'ticket_number' => 'TIC-1',
        'event_type_id' => $eventType->id,
        'started_at' => Carbon::parse('2026-07-16 10:05', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:30', 'Europe/Amsterdam'),
    ]);

    RebuildUserDay::dispatchSync($user->id, '2026-07-16');

    $newActivity = Activity::query()->whereKeyNot($bookedActivity->id)->sole();
    expect($newActivity->started_at->toDateTimeString())->toBe('2026-07-16 10:05:00')
        ->and($newActivity->ended_at->toDateTimeString())->toBe('2026-07-16 10:30:00')
        ->and($newActivity->events->pluck('id')->all())->toBe([$laterEvent->id])
        ->and($bookedActivity->events->pluck('id')->all())->toBe([$bookedEvent->id]);
});
