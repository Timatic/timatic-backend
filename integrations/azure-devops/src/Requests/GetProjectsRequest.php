<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Timatic\AzureDevOps\DataTransferObjects\AzureDevOpsProject;

class GetProjectsRequest extends Request
{
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/_apis/projects';
    }

    protected function defaultQuery(): array
    {
        return ['$top' => 500];
    }

    /** @return array<int, AzureDevOpsProject> */
    public function createDtoFromResponse(Response $response): array
    {
        return array_map(AzureDevOpsProject::fromApi(...), $response->json('value') ?? []);
    }
}
