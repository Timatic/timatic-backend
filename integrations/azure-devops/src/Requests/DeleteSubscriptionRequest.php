<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

class DeleteSubscriptionRequest extends Request
{
    protected Method $method = Method::DELETE;

    public function __construct(private readonly string $subscriptionId) {}

    public function resolveEndpoint(): string
    {
        return '/_apis/hooks/subscriptions/'.$this->subscriptionId;
    }

    public function createDtoFromResponse(Response $response): null
    {
        return null;
    }
}
