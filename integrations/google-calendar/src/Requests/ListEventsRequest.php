<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Requests;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Timatic\GoogleCalendar\DataTransferObjects\CalendarEvent;

class ListEventsRequest extends Request
{
    /**
     * How far back to look for started events. Wider than the sync schedule interval
     * so a delayed or skipped run still gets re-covered by the next one; dedup on
     * Event.external_id (the sequence id), user and start time makes re-fetching
     * already-synced events safe.
     */
    public const LOOKBACK_MINUTES = 60;

    protected Method $method = Method::GET;

    public function __construct(
        private readonly ?CarbonInterface $endingAfter = null,
        private readonly ?CarbonInterface $startingBefore = null,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/calendars/primary/events';
    }

    /**
     * A cancelled event, one without a start time and one that marks absence or a working location
     * carry nothing a time entry could be made from, so they never become a CalendarEvent in the first place.
     *
     * @return Collection<int, CalendarEvent>
     */
    public function createDtoFromResponse(Response $response): Collection
    {
        /** @var array<int, array<string, mixed>> $items */
        $items = $response->json('items') ?? [];

        return new Collection($items)
            ->reject(fn (array $item): bool => ($item['status'] ?? '') === 'cancelled')
            ->reject(fn (array $item): bool => in_array($item['eventType'] ?? 'default', ['outOfOffice', 'workingLocation'], true))
            ->filter(fn (array $item): bool => isset($item['start']['dateTime']))
            ->map(fn (array $item): CalendarEvent => CalendarEvent::fromApiResponse($item))
            ->values();
    }

    protected function defaultQuery(): array
    {
        return [
            'timeMin' => ($this->endingAfter ?? now()->subMinutes(self::LOOKBACK_MINUTES))->toRfc3339String(),
            ...($this->startingBefore === null ? [] : ['timeMax' => $this->startingBefore->toRfc3339String()]),
            'singleEvents' => 'true',
            'orderBy' => 'startTime',
            // Google's maximum, so a sync over a week fits in one page.
            'maxResults' => 2500,
        ];
    }
}
