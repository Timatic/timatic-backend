<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;
use Timatic\AzureDevOps\DataTransferObjects\AzureDevOpsSubscription;

class CreateSubscriptionRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        private readonly string $projectId,
        private readonly string $eventType,
        private readonly string $url,
        private readonly string $secretHeader,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/_apis/hooks/subscriptions';
    }

    /** @return array<string, mixed> */
    protected function defaultBody(): array
    {
        return [
            'publisherId' => 'tfs',
            'eventType' => $this->eventType,
            'resourceVersion' => '1.0',
            'consumerId' => 'webHooks',
            'consumerActionId' => 'httpRequest',
            'publisherInputs' => ['projectId' => $this->projectId],
            'consumerInputs' => [
                'url' => $this->url,
                'httpHeaders' => $this->secretHeader,
                'resourceDetailsToSend' => 'all',
                'messagesToSend' => 'none',
                'detailedMessagesToSend' => 'none',
            ],
        ];
    }

    public function createDtoFromResponse(Response $response): AzureDevOpsSubscription
    {
        return AzureDevOpsSubscription::fromApi($response->json());
    }
}
