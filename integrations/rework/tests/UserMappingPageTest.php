<?php

use App\Models\Integration;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Concerns\LoginUser;
use Timatic\Rework\Filament\Pages\UserMappingPage;
use Timatic\Rework\Requests\GetUsersRequest;

uses(RefreshDatabase::class, LoginUser::class);

afterEach(function () {
    MockClient::destroyGlobal();
});

it('notifies instead of failing when rework rejects the credentials', function () {
    // Given
    $this->loginUser(permissions: ['integrations.read']);
    Filament::setCurrentPanel('admin');
    $integration = Integration::create(['title' => 'Rework', 'type' => 'rework', 'config' => ['api_key' => 'wrong-token', 'company_id' => '5628']]);
    MockClient::global([GetUsersRequest::class => MockResponse::make(['errors' => ['Unauthorized']], 401)]);

    // When / Then
    Livewire::test(UserMappingPage::class, ['record' => $integration->id])
        ->assertOk()
        ->assertNotified(__('rework::rework.user_mapping.notification_credentials_rejected'));
});
