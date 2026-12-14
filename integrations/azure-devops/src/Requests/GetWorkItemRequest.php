<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Timatic\AzureDevOps\DataTransferObjects\AzureDevOpsWorkItem;

class GetWorkItemRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly int $id) {}

    public function resolveEndpoint(): string
    {
        return '/_apis/wit/workitems/'.$this->id;
    }

    protected function defaultQuery(): array
    {
        return ['fields' => implode(',', AzureDevOpsWorkItem::FIELDS)];
    }

    public function createDtoFromResponse(Response $response): AzureDevOpsWorkItem
    {
        return AzureDevOpsWorkItem::fromApi($response->json());
    }
}
