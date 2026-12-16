<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Services;

use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Timatic\GoogleCalendar\Connector;
use Timatic\GoogleCalendar\DataTransferObjects\CalendarEvent;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;

class MeetCallService
{
    public const SOURCE_ID = 'google_meet';

    public const EVENT_TYPE_MEETING_ATTENDED = 'meeting_attended';

    private const MARGIN_MINUTES = 30;

    public function __construct(
        private readonly OAuthService $oauthService,
        private readonly TicketService $ticketService,
        private readonly AttendeeCustomerService $attendeeCustomerService,
    ) {}

    public function findCalendarEvent(int $userId, string $meetingCode, CarbonImmutable $startedAt, CarbonImmutable $endedAt): ?CalendarEvent
    {
        $connection = GoogleCalendarConnection::query()->where('user_id', $userId)->first();

        if ($connection === null) {
            return null;
        }

        $connection = $this->oauthService->refreshIfExpired($connection);

        if ($connection === null) {
            return null;
        }

        $response = new Connector((string) $connection->access_token)->send(new ListEventsRequest(
            endingAfter: $startedAt->subMinutes(self::MARGIN_MINUTES),
            startingBefore: $endedAt->addMinutes(self::MARGIN_MINUTES),
        ));

        $calendarEvents = $response->throw()->dto();

        return $calendarEvents
            ->filter(fn (CalendarEvent $calendarEvent): bool => $calendarEvent->meetingCode === $meetingCode && ! $calendarEvent->isPrivate())
            ->sortBy(fn (CalendarEvent $calendarEvent): float => abs($calendarEvent->startedAt->diffInSeconds($startedAt)))
            ->first();
    }

    public function storeCall(
        int $userId,
        string $meetingCode,
        CarbonImmutable $startedAt,
        CarbonImmutable $endedAt,
        ?CalendarEvent $calendarEvent,
        ?string $fallbackTitle = null,
        ?string $conferenceRecord = null,
    ): void {
        $title = $calendarEvent->title ?? $fallbackTitle;
        $ticket = $calendarEvent === null
            ? null
            : $this->ticketService->findTicketInText($calendarEvent->title, $calendarEvent->description ?? '');

        Event::firstOrCreate([
            'source_id' => self::SOURCE_ID,
            'external_id' => $meetingCode,
            'user_id' => $userId,
            'started_at' => $startedAt,
        ], [
            'event_type_id' => self::EVENT_TYPE_MEETING_ATTENDED,
            'title' => $title === null ? null : mb_substr($title, 0, 255),
            'ticket_id' => $ticket?->id,
            'ticket_number' => $ticket?->number,
            'ticket_type' => $ticket?->type,
            'customer_id' => $ticket->customer_id
                ?? $this->attendeeCustomerService->findCustomerId($calendarEvent->attendeeEmailAddresses ?? []),
            'budget_id' => $ticket?->budget_id,
            'ended_at' => $endedAt,
            'meta_data' => $conferenceRecord === null ? null : ['conferenceRecord' => $conferenceRecord],
        ]);
    }
}
