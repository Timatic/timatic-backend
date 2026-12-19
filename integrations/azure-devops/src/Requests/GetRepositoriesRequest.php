<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Timatic\AzureDevOps\DataTransferObjects\AzureDevOpsRepository;

class GetRepositoriesRequest extends Request
{
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/_apis/git/repositories';
    }

    /** @return array<int, AzureDevOpsRepository> */
    public function createDtoFromResponse(Response $response): array
    {
        return array_map(AzureDevOpsRepository::fromApi(...), $response->json('value') ?? []);
    }
}
