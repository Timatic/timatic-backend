<?php

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

uses(RefreshDatabase::class);

it('returns only the events of the user', function () {
    /** @var User $user */
    $user = $this->loginUser(permissions: ['events.read']);
    $own = Event::factory()->create(['user_id' => $user->id]);
    Event::factory()->create();

    $this->getJson('events')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $own->id);
});

it('filters the events of the user on source and end', function () {
    /** @var User $user */
    $user = $this->loginUser(permissions: ['events.read']);
    $match = Event::factory()->create(['user_id' => $user->id, 'source_id' => 'claude_code', 'ended_at' => '2026-12-14 16:59:28']);
    Event::factory()->create(['user_id' => $user->id, 'source_id' => 'claude_code', 'ended_at' => '2026-12-13 16:59:28']);
    Event::factory()->create(['user_id' => $user->id, 'ended_at' => '2026-12-14 16:59:28']);

    $this->getJson('events?filter[sourceId]=claude_code&filter[endedAt][gte]=2026-12-14&filter[endedAt][lte]=2026-12-14 23:59:59')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $match->id)
        ->assertJsonPath('data.0.attributes.sourceId', 'claude_code');
});
