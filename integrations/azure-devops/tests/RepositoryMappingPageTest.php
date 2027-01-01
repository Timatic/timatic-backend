<?php

use App\Models\Integration;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\OAuth2\GetClientCredentialsTokenRequest;
use Spatie\Permission\Models\Role;
use Timatic\AzureDevOps\Filament\Pages\RepositoryMappingPage;
use Timatic\AzureDevOps\Models\RepositoryMapping;
use Timatic\AzureDevOps\Requests\GetRepositoriesRequest;

afterEach(fn () => MockClient::destroyGlobal());

it('loads the enabled repositories of the organization on first visit', function () {
    config(['services.azure' => ['tenant' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => 'secret-1']]);
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('super_admin'));
    $this->actingAs($user);
    Filament::setCurrentPanel('admin');
    $integration = Integration::factory()->create(['type' => 'azure-devops', 'config' => ['organization' => 'contoso']]);
    MockClient::global([
        GetClientCredentialsTokenRequest::class => MockResponse::make(['access_token' => 'token-1', 'expires_in' => 3600]),
        GetRepositoriesRequest::class => MockResponse::make(['value' => [
            ['id' => 'r-1', 'name' => 'api', 'project' => ['name' => 'Webshop']],
            ['id' => 'r-2', 'name' => 'legacy', 'project' => ['name' => 'Webshop'], 'isDisabled' => true],
        ]]),
    ]);

    Livewire::test(RepositoryMappingPage::class, ['record' => $integration->id])->assertOk();

    expect(RepositoryMapping::all()->map->only(['repository_id', 'project_name', 'repository_name'])->all())
        ->toBe([['repository_id' => 'r-1', 'project_name' => 'Webshop', 'repository_name' => 'api']]);
});
