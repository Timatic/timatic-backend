<?php

use App\DataTransferObjects\GitRemote;
use App\Integrations\Git\GitRepositoryService;
use App\Models\Customer;
use App\Models\Integration;
use Timatic\AzureDevOps\Models\RepositoryMapping;

it('finds the mapping of a repository by its remote', function (string $url) {
    $integration = Integration::create(['title' => 'Azure DevOps', 'type' => 'azure-devops', 'config' => ['organization' => 'contoso']]);
    $customer = Customer::factory()->create();
    RepositoryMapping::create(['integration_id' => $integration->id, 'repository_id' => 'r-1', 'project_name' => 'Web Shop', 'repository_name' => 'Web Shop', 'customer_id' => $customer->id]);

    $mapping = app(GitRepositoryService::class)->findMappingByRemote(GitRemote::fromUrl($url));

    expect($mapping?->customer_id)->toBe($customer->id);
})->with([
    'https' => 'https://dev.azure.com/contoso/Web%20Shop/_git/Web%20Shop',
    'https with user' => 'https://contoso@dev.azure.com/contoso/Web%20Shop/_git/Web%20Shop',
    'repository named after its project' => 'https://dev.azure.com/contoso/_git/Web%20Shop',
    'ssh' => 'git@ssh.dev.azure.com:v3/contoso/Web%20Shop/Web%20Shop',
]);

it('ignores a repository of another organization', function () {
    $integration = Integration::create(['title' => 'Azure DevOps', 'type' => 'azure-devops', 'config' => ['organization' => 'contoso']]);
    RepositoryMapping::create(['integration_id' => $integration->id, 'repository_id' => 'r-1', 'project_name' => 'Webshop', 'repository_name' => 'api', 'customer_id' => Customer::factory()->create()->id]);

    expect(app(GitRepositoryService::class)->findMappingByRemote(GitRemote::fromUrl('https://dev.azure.com/fabrikam/Webshop/_git/api')))->toBeNull();
});
