<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Timatic\AzureDevOps\DataTransferObjects\AzureDevOpsComment;

class GetWorkItemCommentsRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $projectName,
        private readonly int $workItemId,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/'.rawurlencode($this->projectName).'/_apis/wit/workItems/'.$this->workItemId.'/comments';
    }

    protected function defaultQuery(): array
    {
        // Work item comments are only offered as a preview API
        return ['api-version' => '7.1-preview.4', '$top' => 200];
    }

    /** @return array<int, AzureDevOpsComment> */
    public function createDtoFromResponse(Response $response): array
    {
        return array_map(AzureDevOpsComment::fromApi(...), $response->json('comments') ?? []);
    }
}
