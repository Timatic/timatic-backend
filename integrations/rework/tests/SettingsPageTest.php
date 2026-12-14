<?php

use App\Models\Budget;
use App\Models\BudgetType;
use App\Models\Entry;
use App\Models\Integration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Concerns\LoginUser;
use Timatic\Rework\Filament\Pages\SettingsPage;
use Timatic\Rework\Requests\GetLeaveRequestsRequest;
use Timatic\Rework\Requests\GetUsersRequest;

uses(RefreshDatabase::class, LoginUser::class);

afterEach(function () {
    MockClient::destroyGlobal();
});

it('saves the credentials once rework accepts them as a bearer token', function () {
    // Given
    $this->loginUser(permissions: ['integrations.read']);
    Filament::setCurrentPanel('admin');
    $integration = Integration::create(['title' => 'Rework', 'type' => 'rework', 'config' => []]);
    $mockClient = MockClient::global([GetUsersRequest::class => MockResponse::make([])]);

    // When
    Livewire::test(SettingsPage::class, ['record' => $integration->id])
        ->fillForm(['api_key' => 'secret-token', 'company_id' => '5628'])
        ->callAction('save')
        ->assertNotified(__('rework::rework.settings.notification_saved'));

    // Then
    $mockClient->assertSent(fn (GetUsersRequest $request, $response): bool => $response->getPendingRequest()->headers()->get('Authorization') === 'Bearer secret-token');
    expect($integration->refresh()->config)->toMatchArray(['api_key' => 'secret-token', 'company_id' => '5628']);
});

it('keeps the credentials unsaved when rework rejects them', function () {
    // Given
    $this->loginUser(permissions: ['integrations.read']);
    Filament::setCurrentPanel('admin');
    $integration = Integration::create(['title' => 'Rework', 'type' => 'rework', 'config' => []]);
    MockClient::global([GetUsersRequest::class => MockResponse::make(['errors' => ['Unauthorized']], 401)]);

    // When
    Livewire::test(SettingsPage::class, ['record' => $integration->id])
        ->fillForm(['api_key' => 'wrong-token', 'company_id' => '5628'])
        ->callAction('save')
        ->assertNotified(__('rework::rework.settings.notification_credentials_rejected'));

    // Then
    expect($integration->refresh()->config)->toBe([]);
});

it('syncs the leave from the chosen date', function () {
    // Given
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04 10:00', 'Europe/Amsterdam'));
    $this->loginUser(permissions: ['integrations.read']);
    Filament::setCurrentPanel('admin');
    $integration = Integration::create(['title' => 'Rework', 'type' => 'rework', 'config' => ['api_key' => 'token', 'company_id' => '5628']]);
    Budget::factory()->create(['budget_type_id' => BudgetType::LEAVE]);
    $user = User::factory()->create(['email' => 'jane@acme.test']);
    MockClient::global([
        GetLeaveRequestsRequest::class => MockResponse::make([[
            'id' => 1,
            'status' => 'ok',
            'user' => ['id' => 7, 'email' => 'jane@acme.test'],
            'slots' => [['id' => 10, 'date' => '2026-12-02', 'hours' => 8]],
        ]]),
    ]);

    // When
    Livewire::test(SettingsPage::class, ['record' => $integration->id])
        ->callAction('syncLeave', ['from' => '2026-12-02'])
        ->assertNotified(__('rework::rework.settings.notification_leave_synced'));

    // Then
    expect(Entry::where('user_id', $user->id)->count())->toBe(1);
});

it('notifies when rework rejects the credentials during a leave sync', function () {
    // Given
    $this->loginUser(permissions: ['integrations.read']);
    Filament::setCurrentPanel('admin');
    $integration = Integration::create(['title' => 'Rework', 'type' => 'rework', 'config' => ['api_key' => 'token', 'company_id' => '5628']]);
    Budget::factory()->create(['budget_type_id' => BudgetType::LEAVE]);
    MockClient::global([GetLeaveRequestsRequest::class => MockResponse::make(['errors' => ['Unauthorized']], 401)]);

    // When / Then
    Livewire::test(SettingsPage::class, ['record' => $integration->id])
        ->callAction('syncLeave', ['from' => today()->toDateString()])
        ->assertNotified(__('rework::rework.settings.notification_credentials_rejected'));
});
