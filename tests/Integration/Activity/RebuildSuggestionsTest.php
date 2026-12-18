<?php

use App\Events\ActivitiesRebuilt;
use App\Events\EventCreated;
use App\Jobs\RebuildActivities;
use App\Jobs\RebuildSuggestions;
use App\Models\Activity;
use App\Models\Budget;
use App\Models\Customer;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Source;
use App\Models\SuggestionBlock;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('rebuilding suggestions projects a suggestion with its blocks from the activities of the day', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
    $user = User::factory()->create();
    $event = Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);

    RebuildActivities::dispatchSync($user->id, '2026-07-16');
    RebuildSuggestions::dispatchSync($user->id, '2026-07-16');

    $block = SuggestionBlock::sole();
    $suggestion = EntrySuggestion::sole();
    expect($block->started_at->toDateTimeString())->toBe('2026-07-16 09:00:00')
        ->and($block->ended_at->toDateTimeString())->toBe('2026-07-16 09:30:00')
        ->and($block->entry_suggestion_id)->toBe($suggestion->id)
        ->and($suggestion->date)->toBe('2026-07-16')
        ->and($event->fresh()->suggestionBlocks->pluck('id')->all())->toBe([$block->id]);
});

test('rebuilding force-deletes the open suggestions of the day and their blocks', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
    $user = User::factory()->create();
    $staleSuggestion = EntrySuggestion::factory()->create([
        'user_id' => $user->id,
        'date' => '2026-07-16',
    ]);
    $staleBlock = SuggestionBlock::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $staleSuggestion->id,
        'started_at' => Carbon::parse('2026-07-16 08:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 08:30', 'Europe/Amsterdam'),
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);

    RebuildActivities::dispatchSync($user->id, '2026-07-16');
    RebuildSuggestions::dispatchSync($user->id, '2026-07-16');

    expect(SuggestionBlock::query()->whereKey($staleBlock->id)->exists())->toBeFalse()
        ->and(EntrySuggestion::withTrashed()->whereKey($staleSuggestion->id)->exists())->toBeFalse()
        ->and(EntrySuggestion::count())->toBe(1)
        ->and(SuggestionBlock::count())->toBe(1);
});

test('a dismissed suggestion suppresses its group but the activity is still saved', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
    $user = User::factory()->create();
    $dismissed = EntrySuggestion::factory()->create([
        'user_id' => $user->id,
        'date' => '2026-07-16',
        'customer_id' => 'customerX',
        'budget_id' => null,
        'ticket_number' => 'TIC-1',
        'is_internal' => null,
        'deleted_at' => now(),
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);

    RebuildActivities::dispatchSync($user->id, '2026-07-16');
    RebuildSuggestions::dispatchSync($user->id, '2026-07-16');

    expect(EntrySuggestion::count())->toBe(0)
        ->and(EntrySuggestion::withTrashed()->whereKey($dismissed->id)->exists())->toBeTrue()
        ->and(SuggestionBlock::count())->toBe(0)
        ->and(Activity::count())->toBe(1);
});

test('an entry blocks its period and entry-backed suggestions and their blocks survive the rebuild', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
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
    $acceptedBlock = SuggestionBlock::factory()->create([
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

    RebuildActivities::dispatchSync($user->id, '2026-07-16');
    RebuildSuggestions::dispatchSync($user->id, '2026-07-16');

    $block = SuggestionBlock::query()->whereKeyNot($acceptedBlock->id)->sole();
    expect($block->started_at->toDateTimeString())->toBe('2026-07-16 09:30:00')
        ->and($block->ended_at->toDateTimeString())->toBe('2026-07-16 10:00:00')
        ->and(EntrySuggestion::query()->whereKey($acceptedSuggestion->id)->exists())->toBeTrue()
        ->and(SuggestionBlock::query()->whereKey($acceptedBlock->id)->exists())->toBeTrue();
});

test('the unique id combines user and date', function () {
    expect((new RebuildSuggestions(1, '2026-07-16'))->uniqueId())->toBe('1:2026-07-16');
});

test('a customerless event takes customer, budget and ticket from the entry booked on the previous event of its sequence', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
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
    SuggestionBlock::factory()->create([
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

    RebuildActivities::dispatchSync($user->id, '2026-07-16');
    RebuildSuggestions::dispatchSync($user->id, '2026-07-16');

    $suggestion = EntrySuggestion::query()->where('date', '2026-07-16')->sole();
    expect((int) $suggestion->customer_id)->toBe($budget->customer_id)
        ->and($suggestion->budget_id)->toBe($budget->id)
        ->and($suggestion->ticket_number)->toBe('TIC-1')
        ->and($suggestion->is_internal)->toBeFalse();
});

test('a dismissed suggestion for the customer learned from the event sequence stays dismissed', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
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
    SuggestionBlock::factory()->create([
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

    RebuildActivities::dispatchSync($user->id, '2026-07-16');
    RebuildSuggestions::dispatchSync($user->id, '2026-07-16');

    expect(EntrySuggestion::query()->where('date', '2026-07-16')->exists())->toBeFalse()
        ->and((int) Activity::query()->where('started_at', '>=', '2026-07-16')->sole()->customer_id)->toBe($budget->customer_id);
});

test('a calendar item is suggested like the entry booked on its sequence without rebuilding activities', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
    $user = User::factory()->create();
    $source = Source::factory()->create();
    $budget = Budget::factory()->create();
    $plannedTypeId = EventType::factory()->create(['weight' => 75, 'is_planned' => true])->id;
    $previousMeeting = Event::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'external_id' => 'weekly-sync',
        'customer_id' => null,
        'event_type_id' => $plannedTypeId,
        'started_at' => Carbon::parse('2026-07-09 10:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-09 10:30', 'Europe/Amsterdam'),
    ]);
    $bookedSuggestion = EntrySuggestion::factory()->create(['user_id' => $user->id, 'date' => '2026-07-09']);
    SuggestionBlock::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $bookedSuggestion->id,
    ])->events()->attach($previousMeeting);
    Entry::factory()->create([
        'user_id' => $user->id,
        'entry_suggestion_id' => $bookedSuggestion->id,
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
        'event_type_id' => $plannedTypeId,
        'started_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:30', 'Europe/Amsterdam'),
    ]);

    RebuildSuggestions::dispatchSync($user->id, '2026-07-16');

    $suggestion = EntrySuggestion::query()->where('date', '2026-07-16')->sole();
    expect((int) $suggestion->customer_id)->toBe($budget->customer_id)
        ->and($suggestion->budget_id)->toBe($budget->id)
        ->and($suggestion->ticket_number)->toBe('TIC-1')
        ->and(Activity::count())->toBe(0);
});
