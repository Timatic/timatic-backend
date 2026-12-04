<?php

use App\Models\Budget;
use App\Models\BudgetType;
use App\Models\Entry;
use App\Models\Integration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Timatic\Rework\Exceptions\LeaveSyncMisconfiguredException;
use Timatic\Rework\Requests\GetLeaveRequestsRequest;

uses(RefreshDatabase::class);

afterEach(function () {
    MockClient::destroyGlobal();
});

it('succeeds without a Rework integration', function () {
    $this->artisan('rework:sync-leave')->assertSuccessful();
});

it('throws when no leave budget exists', function () {
    Integration::create(['name' => 'Rework Test', 'type' => 'rework', 'config' => []]);

    $this->artisan('rework:sync-leave');
})->throws(LeaveSyncMisconfiguredException::class);

it('creates a leave entry for each day from the given date up to today', function () {
    // Given
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04 10:00', 'Europe/Amsterdam'));
    Integration::create(['name' => 'Rework Test', 'type' => 'rework', 'config' => ['api_key' => 'token', 'company_id' => '5628']]);
    $leaveBudget = Budget::factory()->create(['budget_type_id' => BudgetType::LEAVE]);
    $user = User::factory()->create(['email' => 'jane@acme.test']);
    MockClient::global([
        GetLeaveRequestsRequest::class => MockResponse::make([[
            'id' => 1,
            'status' => 'ok',
            'user' => ['id' => 7, 'email' => 'jane@acme.test'],
            'slots' => [
                ['id' => 10, 'date' => '2026-12-01', 'hours' => 8],
                ['id' => 11, 'date' => '2026-12-02', 'hours' => 8],
                ['id' => 12, 'date' => '2026-12-03', 'hours' => 4],
                ['id' => 13, 'date' => '2026-12-07', 'hours' => 8],
            ],
        ]]),
    ]);

    // When
    $this->artisan('rework:sync-leave', ['--from' => '2026-12-02'])->assertSuccessful();

    // Then
    $entries = Entry::where('user_id', $user->id)->where('budget_id', $leaveBudget->id)->orderBy('started_at')->get();
    expect($entries->map(fn (Entry $entry): array => [
        $entry->started_at->setTimezone('Europe/Amsterdam')->format('Y-m-d H:i'),
        $entry->ended_at->setTimezone('Europe/Amsterdam')->format('Y-m-d H:i'),
    ])->all())->toBe([
        ['2026-12-02 09:00', '2026-12-02 17:00'],
        ['2026-12-03 09:00', '2026-12-03 13:00'],
    ]);
});
