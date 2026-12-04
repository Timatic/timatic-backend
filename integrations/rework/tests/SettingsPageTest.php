<?php

use App\Models\Integration;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Concerns\LoginUser;
use Timatic\Rework\Filament\Pages\SettingsPage;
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
