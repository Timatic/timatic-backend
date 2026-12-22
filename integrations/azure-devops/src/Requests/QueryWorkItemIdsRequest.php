<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;

class QueryWorkItemIdsRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        private readonly string $wiql,
        private readonly int $limit,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/_apis/wit/wiql';
    }

    protected function defaultQuery(): array
    {
        return ['$top' => $this->limit];
    }

    /** @return array<string, mixed> */
    protected function defaultBody(): array
    {
        return ['query' => $this->wiql];
    }

    /** @return array<int, int> */
    public function createDtoFromResponse(Response $response): array
    {
        return array_map(fn (array $workItem): int => (int) $workItem['id'], $response->json('workItems') ?? []);
    }
}
