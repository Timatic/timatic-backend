<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps;

use Saloon\Helpers\OAuth2\OAuthConfig;
use Saloon\Http\Connector as SaloonConnector;
use Saloon\Traits\OAuth2\ClientCredentialsGrant;

/**
 * Signs Timatic in to Azure DevOps as the service principal of the Entra app it already uses for logging in.
 */
class TokenConnector extends SaloonConnector
{
    use ClientCredentialsGrant;

    private const string AZURE_DEVOPS_RESOURCE_SCOPE = '499b84ac-1321-427f-aa17-267ca6975798/.default';

    public function __construct(private readonly ApiCredentials $credentials) {}

    public function resolveBaseUrl(): string
    {
        return 'https://login.microsoftonline.com/'.$this->credentials->tenantId.'/oauth2/v2.0';
    }

    protected function defaultOauthConfig(): OAuthConfig
    {
        return OAuthConfig::make()
            ->setClientId($this->credentials->clientId)
            ->setClientSecret($this->credentials->clientSecret)
            ->setTokenEndpoint('/token')
            ->setDefaultScopes([self::AZURE_DEVOPS_RESOURCE_SCOPE]);
    }
}
