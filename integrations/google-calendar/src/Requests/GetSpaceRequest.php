<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Timatic\GoogleCalendar\DataTransferObjects\MeetSpace;

class GetSpaceRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $spaceName) {}

    public function resolveEndpoint(): string
    {
        return "/{$this->spaceName}";
    }

    public function createDtoFromResponse(Response $response): MeetSpace
    {
        return new MeetSpace(meetingCode: (string) $response->json('meetingCode'));
    }
}
