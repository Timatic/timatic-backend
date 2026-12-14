<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;
use Timatic\AzureDevOps\DataTransferObjects\AzureDevOpsWorkItem;

class GetWorkItemsRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /** @param array<int, int> $ids at most 200 */
    public function __construct(private readonly array $ids) {}

    public function resolveEndpoint(): string
    {
        return '/_apis/wit/workitemsbatch';
    }

    /** @return array<string, mixed> */
    protected function defaultBody(): array
    {
        return ['ids' => $this->ids, 'fields' => AzureDevOpsWorkItem::FIELDS, 'errorPolicy' => 'omit'];
    }

    /** @return array<int, AzureDevOpsWorkItem> */
    public function createDtoFromResponse(Response $response): array
    {
        return array_map(AzureDevOpsWorkItem::fromApi(...), array_values(array_filter($response->json('value') ?? [])));
    }
}
