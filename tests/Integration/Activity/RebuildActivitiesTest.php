<?php

use App\Events\ActivitiesRebuilt;
use App\Events\EventCreated;
use App\Jobs\RebuildActivities;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('rebuilding activities projects the activities of a day from its events and announces it', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
    $user = User::factory()->create();
    $event = Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => 'customerX',
        'ticket_number' => 'TIC-1',
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:02', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:31', 'Europe/Amsterdam'),
    ]);

    RebuildActivities::dispatchSync($user->id, '2026-07-16');

    $activity = Activity::sole();
    expect($activity->started_at->toDateTimeString())->toBe('2026-07-16 09:02:00')
        ->and($activity->ended_at->toDateTimeString())->toBe('2026-07-16 09:31:00')
        ->and($event->fresh()->activities->pluck('id')->all())->toBe([$activity->id]);
    Illuminate\Support\Facades\Event::assertDispatched(
        ActivitiesRebuilt::class,
        fn (ActivitiesRebuilt $rebuilt) => $rebuilt->userId === $user->id && $rebuilt->date === '2026-07-16',
    );
});

test('rebuilding activities replaces the previous activities of the day', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
    $user = User::factory()->create();
    $staleActivity = Activity::factory()->create([
        'user_id' => $user->id,
        'started_at' => Carbon::parse('2026-07-16 08:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 08:30', 'Europe/Amsterdam'),
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);

    RebuildActivities::dispatchSync($user->id, '2026-07-16');

    expect(Activity::sole()->id)->not->toBe($staleActivity->id);
});

test('a booked entry leaves the activity as it was observed', function () {
    Illuminate\Support\Facades\Event::fake([EventCreated::class, ActivitiesRebuilt::class]);
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    Entry::factory()->create([
        'user_id' => $user->id,
        'customer_id' => $customer->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:20', 'Europe/Amsterdam'),
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'customer_id' => $customer->id,
        'event_type_id' => EventType::factory()->create(['weight' => 1])->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);

    RebuildActivities::dispatchSync($user->id, '2026-07-16');

    $activity = Activity::sole();
    expect($activity->started_at->toDateTimeString())->toBe('2026-07-16 09:00:00')
        ->and($activity->ended_at->toDateTimeString())->toBe('2026-07-16 09:30:00');
});

test('the unique id combines user and date', function () {
    expect((new RebuildActivities(1, '2026-07-16'))->uniqueId())->toBe('1:2026-07-16');
});
