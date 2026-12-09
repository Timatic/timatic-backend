<?php

use App\Models\Entry;
use App\Models\MonthlyActiveUser;
use Carbon\Carbon;
use Tests\Concerns\LoginUser;

uses(LoginUser::class);

beforeEach(function () {
    $this->loginUser(permissions: ['user', 'usage.read']);
});

it('returns one row per month, closed months from their snapshot', function () {
    MonthlyActiveUser::factory()->count(3)->create(['period' => '2026-10']);
    Entry::factory()->count(2)->create([
        'started_at' => Carbon::create(2026, 12, 3, 9, timezone: 'Europe/Amsterdam')->utc(),
        'ended_at' => Carbon::create(2026, 12, 3, 10, timezone: 'Europe/Amsterdam')->utc(),
    ]);

    $this->getJson('active-user-totals?filter[from]=2026-10&filter[to]=2026-12')
        ->assertSuccessful()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.id', '2026-10')
        ->assertJsonPath('data.0.attributes.activeUsers', 3)
        ->assertJsonPath('data.0.attributes.isClosed', true)
        ->assertJsonPath('data.1.attributes.activeUsers', 0)
        ->assertJsonPath('data.2.id', '2026-12')
        ->assertJsonPath('data.2.attributes.activeUsers', 2)
        ->assertJsonPath('data.2.attributes.isClosed', false);
});

it('refuses a range that ends before it starts', function () {
    $this->getJson('active-user-totals?filter[from]=2026-12&filter[to]=2026-10')->assertUnprocessable();
});

it('refuses a range longer than 24 months', function () {
    $this->getJson('active-user-totals?filter[from]=2024-01&filter[to]=2026-12')->assertUnprocessable();
});

it('is only for users who may read usage', function () {
    $this->loginUser(permissions: ['user']);

    $this->getJson('active-user-totals?filter[from]=2026-10&filter[to]=2026-12')->assertForbidden();
});
