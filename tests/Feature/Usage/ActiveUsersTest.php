<?php

use App\Models\Entry;
use App\Models\Event;
use App\Models\MonthlyActiveUser;
use App\Models\User;
use Carbon\Carbon;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

beforeEach(function () {
    $this->loginUser(permissions: ['user', 'usage.read']);
});

it('counts a user with an entry in the month', function () {
    $user = User::factory()->create();
    Entry::factory()->create([
        'user_id' => $user->id,
        'started_at' => Carbon::create(2026, 12, 3, 9, timezone: 'Europe/Amsterdam')->utc(),
        'ended_at' => Carbon::create(2026, 12, 3, 10, timezone: 'Europe/Amsterdam')->utc(),
    ]);

    $this->getJson('active-users?filter[period]=2026-12')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.type', 'activeUsers')
        ->assertJsonPath('data.0.attributes.userId', (string) $user->id)
        ->assertJsonPath('data.0.attributes.isClosed', false);
});

it('counts a user with only an event in the month', function () {
    $user = User::factory()->create();
    Event::factory()->create([
        'user_id' => $user->id,
        'started_at' => null,
        'ended_at' => Carbon::create(2026, 12, 8, 14, timezone: 'Europe/Amsterdam')->utc(),
    ]);

    $this->getJson('active-users?filter[period]=2026-12')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.attributes.userId', (string) $user->id);
});

it('counts a user once, from their first activity', function () {
    $user = User::factory()->create();
    Entry::factory()->create([
        'user_id' => $user->id,
        'started_at' => Carbon::create(2026, 12, 10, 9, timezone: 'Europe/Amsterdam')->utc(),
        'ended_at' => Carbon::create(2026, 12, 10, 10, timezone: 'Europe/Amsterdam')->utc(),
    ]);
    Event::factory()->create([
        'user_id' => $user->id,
        'started_at' => Carbon::create(2026, 12, 2, 9, timezone: 'Europe/Amsterdam')->utc(),
        'ended_at' => Carbon::create(2026, 12, 2, 9, 30, timezone: 'Europe/Amsterdam')->utc(),
    ]);

    $response = $this->getJson('active-users?filter[period]=2026-12')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data');

    expect(Carbon::parse($response->json('data.0.attributes.firstActivityAt'))->tz('Europe/Amsterdam')->day)->toBe(2);
});

it('splits months in the preferred timezone', function () {
    $user = User::factory()->create();
    // 23:30 UTC on 30 November is 00:30 on 1 December in Amsterdam
    Entry::factory()->create([
        'user_id' => $user->id,
        'started_at' => Carbon::create(2026, 11, 30, 23, 30, timezone: 'UTC'),
        'ended_at' => Carbon::create(2026, 12, 1, 0, 30, timezone: 'UTC'),
    ]);

    $this->getJson('active-users?filter[period]=2026-11')->assertJsonCount(0, 'data');
    $this->getJson('active-users?filter[period]=2026-12')->assertJsonCount(1, 'data');
});

it('does not count a deleted entry', function () {
    $entry = Entry::factory()->create([
        'started_at' => Carbon::create(2026, 12, 3, 9, timezone: 'Europe/Amsterdam')->utc(),
        'ended_at' => Carbon::create(2026, 12, 3, 10, timezone: 'Europe/Amsterdam')->utc(),
    ]);
    $entry->delete();

    $this->getJson('active-users?filter[period]=2026-12')->assertJsonCount(0, 'data');
});

it('answers a closed month from its snapshot, not from the entries', function () {
    $billedUser = User::factory()->create();
    MonthlyActiveUser::factory()->create(['period' => '2026-11', 'user_id' => $billedUser->id]);
    // Booked after the month closed: does not change who was billed
    Entry::factory()->create([
        'started_at' => Carbon::create(2026, 11, 20, 9, timezone: 'Europe/Amsterdam')->utc(),
        'ended_at' => Carbon::create(2026, 11, 20, 10, timezone: 'Europe/Amsterdam')->utc(),
    ]);

    $this->getJson('active-users?filter[period]=2026-11')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.attributes.userId', (string) $billedUser->id)
        ->assertJsonPath('data.0.attributes.isClosed', true);
});

it('needs a period in the Y-m format', function () {
    $this->getJson('active-users?filter[period]=december')->assertUnprocessable();
});

it('is only for users who may read usage', function () {
    $this->loginUser(permissions: ['user']);

    $this->getJson('active-users?filter[period]=2026-12')->assertForbidden();
});
