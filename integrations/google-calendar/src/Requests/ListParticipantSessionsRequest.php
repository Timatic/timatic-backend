<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\PaginationPlugin\Contracts\Paginatable;
use Timatic\GoogleCalendar\DataTransferObjects\ParticipantSession;

class ListParticipantSessionsRequest extends Request implements Paginatable
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $participantName) {}

    public function resolveEndpoint(): string
    {
        return "/{$this->participantName}/participantSessions";
    }

    /** @return Collection<int, ParticipantSession> */
    public function createDtoFromResponse(Response $response): Collection
    {
        /** @var list<array{startTime: string, endTime?: string}> $participantSessions */
        $participantSessions = $response->json('participantSessions') ?? [];

        return new Collection($participantSessions)
            ->filter(fn (array $participantSession): bool => isset($participantSession['endTime']))
            ->map(fn (array $participantSession): ParticipantSession => new ParticipantSession(
                startedAt: CarbonImmutable::parse($participantSession['startTime'])->utc(),
                endedAt: CarbonImmutable::parse($participantSession['endTime'])->utc(),
            ))
            ->values();
    }
}
