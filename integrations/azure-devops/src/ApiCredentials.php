<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps;

final readonly class ApiCredentials
{
    public function __construct(
        public string $tenantId,
        public string $clientId,
        public string $clientSecret,
        public string $organization,
    ) {}

    public static function forOrganization(string $organization): self
    {
        return new self(
            tenantId: (string) config('services.azure.tenant'),
            clientId: (string) config('services.azure.client_id'),
            clientSecret: (string) config('services.azure.client_secret'),
            organization: $organization,
        );
    }
}
