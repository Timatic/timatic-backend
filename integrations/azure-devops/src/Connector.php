<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps;

use Illuminate\Support\Facades\Cache;
use Saloon\Contracts\Authenticator;
use Saloon\Http\Auth\TokenAuthenticator;
use Saloon\Http\Connector as SaloonConnector;

class Connector extends SaloonConnector
{
    private const string API_VERSION = '7.1';

    public function __construct(private readonly ApiCredentials $credentials) {}

    public static function hasCredentials(ApiCredentials $credentials): bool
    {
        return filled($credentials->tenantId) && filled($credentials->clientId) && filled($credentials->clientSecret) && filled($credentials->organization);
    }

    public function resolveBaseUrl(): string
    {
        return 'https://dev.azure.com/'.rawurlencode($this->credentials->organization);
    }

    protected function defaultAuth(): Authenticator
    {
        $token = Cache::get($this->tokenCacheKey());

        if (! is_string($token)) {
            $authenticator = new TokenConnector($this->credentials)->getAccessToken();
            $token = $authenticator->getAccessToken();
            Cache::put($this->tokenCacheKey(), $token, $authenticator->getExpiresAt()?->modify('-1 minute') ?? now()->addMinutes(30));
        }

        return new TokenAuthenticator($token);
    }

    protected function defaultHeaders(): array
    {
        return ['Accept' => 'application/json'];
    }

    protected function defaultQuery(): array
    {
        return ['api-version' => self::API_VERSION];
    }

    private function tokenCacheKey(): string
    {
        return 'azure-devops.token.'.$this->credentials->tenantId.'.'.$this->credentials->clientId;
    }
}
