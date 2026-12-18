<?php

use App\Events\ActivitiesRebuilt;
use App\Jobs\RebuildActivities;
use App\Jobs\RebuildSuggestions;
use App\Models\Entry;
use App\Models\Event;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

test('creating an event dispatches a rebuild of the activities of its day', function () {
    Queue::fake();
    $user = User::factory()->create();

    Event::factory()->create([
        'user_id' => $user->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);

    Queue::assertPushed(RebuildActivities::class, fn (RebuildActivities $job) => $job->userId === $user->id && $job->date === '2026-07-16' && $job->delay === null);
    Queue::assertPushed(RebuildActivities::class, 1);
});

test('an event spanning midnight dispatches a rebuild for both days', function () {
    Queue::fake();
    $user = User::factory()->create();

    Event::factory()->create([
        'user_id' => $user->id,
        'started_at' => Carbon::parse('2026-07-16 23:50', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-17 00:30', 'Europe/Amsterdam'),
    ]);

    Queue::assertPushed(RebuildActivities::class, 2);
    Queue::assertPushed(RebuildActivities::class, fn (RebuildActivities $job) => $job->date === '2026-07-16');
    Queue::assertPushed(RebuildActivities::class, fn (RebuildActivities $job) => $job->date === '2026-07-17');
});

test('saving an entry dispatches a delayed rebuild of the suggestions of its day', function () {
    Queue::fake();
    $user = User::factory()->create();

    Entry::factory()->create([
        'user_id' => $user->id,
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
    ]);

    Queue::assertPushed(RebuildSuggestions::class, fn (RebuildSuggestions $job) => $job->userId === $user->id && $job->date === '2026-07-16' && $job->delay === 60);
    Queue::assertNotPushed(RebuildActivities::class);
});

test('moving an entry to another day dispatches a rebuild for both days', function () {
    $entry = Entry::factory()->create([
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
    ]);
    Queue::fake();

    $entry->update([
        'started_at' => Carbon::parse('2026-07-17 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-17 10:00', 'Europe/Amsterdam'),
    ]);

    Queue::assertPushed(RebuildSuggestions::class, 2);
    Queue::assertPushed(RebuildSuggestions::class, fn (RebuildSuggestions $job) => $job->date === '2026-07-16');
    Queue::assertPushed(RebuildSuggestions::class, fn (RebuildSuggestions $job) => $job->date === '2026-07-17');
});

test('deleting an entry dispatches a rebuild for its day', function () {
    $entry = Entry::factory()->create([
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 10:00', 'Europe/Amsterdam'),
    ]);
    Queue::fake();

    $entry->delete();

    Queue::assertPushed(RebuildSuggestions::class, fn (RebuildSuggestions $job) => $job->date === '2026-07-16');
});

test('deleting an event dispatches a rebuild for its day', function () {
    $event = Event::factory()->create([
        'started_at' => Carbon::parse('2026-07-16 09:00', 'Europe/Amsterdam'),
        'ended_at' => Carbon::parse('2026-07-16 09:30', 'Europe/Amsterdam'),
    ]);
    Queue::fake();

    $event->delete();

    Queue::assertPushed(RebuildActivities::class, fn (RebuildActivities $job) => $job->date === '2026-07-16');
});

test('rebuilt activities dispatch a delayed rebuild of the suggestions of that day', function () {
    Queue::fake();

    ActivitiesRebuilt::dispatch(7, '2026-07-16');

    Queue::assertPushed(RebuildSuggestions::class, fn (RebuildSuggestions $job) => $job->userId === 7 && $job->date === '2026-07-16' && $job->delay === 60);
});
