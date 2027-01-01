<?php

use App\Models\Integration;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\OAuth2\GetClientCredentialsTokenRequest;
use Spatie\Permission\Models\Role;
use Timatic\AzureDevOps\Filament\Pages\SettingsPage;
use Timatic\AzureDevOps\Models\ProjectMapping;
use Timatic\AzureDevOps\Requests\CreateSubscriptionRequest;

afterEach(fn () => MockClient::destroyGlobal());

it('saves the title and organization', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('super_admin'));
    $this->actingAs($user);
    Filament::setCurrentPanel('admin');
    $integration = Integration::factory()->create(['type' => 'azure-devops', 'config' => []]);

    Livewire::test(SettingsPage::class, ['record' => $integration->id])
        ->fillForm(['title' => 'Contoso DevOps', 'organization' => 'contoso'])
        ->callAction('save');

    expect($integration->fresh())
        ->title->toBe('Contoso DevOps')
        ->config->toMatchArray(['organization' => 'contoso']);
});

it('subscribes every linked project to the service hooks', function () {
    config(['services.azure' => ['tenant' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => 'secret-1']]);
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('super_admin'));
    $this->actingAs($user);
    Filament::setCurrentPanel('admin');
    $integration = Integration::factory()->create(['type' => 'azure-devops', 'config' => ['organization' => 'contoso']]);
    ProjectMapping::create(['integration_id' => $integration->id, 'project_id' => 'p-1', 'project_name' => 'Webshop']);
    $mockClient = MockClient::global([
        GetClientCredentialsTokenRequest::class => MockResponse::make(['access_token' => 'token-1', 'expires_in' => 3600]),
        CreateSubscriptionRequest::class => MockResponse::make(['id' => 'sub-1']),
    ]);

    Livewire::test(SettingsPage::class, ['record' => $integration->id])
        ->callAction('installServiceHooks');

    $config = $integration->fresh()->config;
    expect($config['subscription_ids'])->toBe(['sub-1', 'sub-1', 'sub-1', 'sub-1', 'sub-1'])
        ->and($config['webhook_secret'])->toBeString();
    $mockClient->assertSent(fn ($request) => $request instanceof CreateSubscriptionRequest
        && $request->body()->all()['eventType'] === 'git.push'
        && $request->body()->all()['publisherInputs'] === ['projectId' => 'p-1']
        && $request->body()->all()['consumerInputs']['httpHeaders'] === 'X-Timatic-Secret:'.$config['webhook_secret']);
});
