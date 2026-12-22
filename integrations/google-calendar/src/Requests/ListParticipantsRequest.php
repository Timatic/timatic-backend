<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Requests;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\PaginationPlugin\Contracts\Paginatable;
use Timatic\GoogleCalendar\DataTransferObjects\Participant;

class ListParticipantsRequest extends Request implements Paginatable
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $conferenceRecordName) {}

    public function resolveEndpoint(): string
    {
        return "/{$this->conferenceRecordName}/participants";
    }

    /** @return Collection<int, Participant> */
    public function createDtoFromResponse(Response $response): Collection
    {
        /** @var list<array{name: string, signedinUser?: array{user: string, displayName?: string}, anonymousUser?: array{displayName?: string}, phoneUser?: array{displayName?: string}}> $participants */
        $participants = $response->json('participants') ?? [];

        return new Collection($participants)->map(fn (array $participant): Participant => new Participant(
            name: $participant['name'],
            googleUserId: isset($participant['signedinUser']) ? Str::after($participant['signedinUser']['user'], 'users/') : null,
            displayName: $participant['signedinUser']['displayName'] ?? $participant['anonymousUser']['displayName'] ?? $participant['phoneUser']['displayName'] ?? null,
        ));
    }
}
