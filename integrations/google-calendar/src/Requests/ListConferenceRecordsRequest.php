<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\PaginationPlugin\Contracts\Paginatable;
use Timatic\GoogleCalendar\DataTransferObjects\ConferenceRecord;

class ListConferenceRecordsRequest extends Request implements Paginatable
{
    protected Method $method = Method::GET;

    public function __construct(private readonly CarbonImmutable $endedSince) {}

    public function resolveEndpoint(): string
    {
        return '/conferenceRecords';
    }

    /** @return Collection<int, ConferenceRecord> */
    public function createDtoFromResponse(Response $response): Collection
    {
        /** @var list<array{name: string, space: string}> $conferenceRecords */
        $conferenceRecords = $response->json('conferenceRecords') ?? [];

        return new Collection($conferenceRecords)->map(fn (array $conferenceRecord): ConferenceRecord => new ConferenceRecord(
            name: $conferenceRecord['name'],
            spaceName: $conferenceRecord['space'],
        ));
    }

    protected function defaultQuery(): array
    {
        return ['filter' => 'end_time>="'.$this->endedSince->toIso8601ZuluString().'"'];
    }
}
