<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Services;

use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Timatic\GoogleCalendar\Connector;
use Timatic\GoogleCalendar\DataTransferObjects\AttendedCall;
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

    /** @return Collection<int, CalendarEvent> */
    public function fetchCalendarEvents(int $userId, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        $connection = GoogleCalendarConnection::query()->where('user_id', $userId)->first();

        if ($connection === null) {
            return new Collection;
        }

        $connection = $this->oauthService->refreshIfExpired($connection);

        if ($connection === null) {
            return new Collection;
        }

        $response = new Connector((string) $connection->access_token)->send(new ListEventsRequest(
            endingAfter: $from->subMinutes(self::MARGIN_MINUTES),
            startingBefore: $until->addMinutes(self::MARGIN_MINUTES),
        ));

        return $response->throw()->dto();
    }

    /** @param Collection<int, CalendarEvent> $calendarEvents */
    public function findCalendarEvent(AttendedCall $call, Collection $calendarEvents): ?CalendarEvent
    {
        return $calendarEvents
            ->filter(fn (CalendarEvent $calendarEvent): bool => $calendarEvent->meetingCode === $call->meetingCode && ! $calendarEvent->isPrivate())
            ->filter(fn (CalendarEvent $calendarEvent): bool => $calendarEvent->endedAt->gte($call->startedAt()->subMinutes(self::MARGIN_MINUTES))
                && $calendarEvent->startedAt->lte($call->endedAt()->addMinutes(self::MARGIN_MINUTES)))
            ->sortBy(fn (CalendarEvent $calendarEvent): float => abs($calendarEvent->startedAt->diffInSeconds($call->startedAt())))
            ->first();
    }

    /** @return Builder<Event> */
    public function unbookedCallsWithoutTitle(int $userId): Builder
    {
        return Event::query()
            ->where('source_id', self::SOURCE_ID)
            ->where('user_id', $userId)
            ->whereNull('title')
            ->whereDoesntHave('activities.entrySuggestion.entry');
    }

    public function storeCall(int $userId, AttendedCall $call, ?CalendarEvent $calendarEvent, ?string $fallbackTitle = null): void
    {
        $title = $calendarEvent->title ?? $fallbackTitle;
        $ticket = $calendarEvent === null
            ? null
            : $this->ticketService->findTicketInText($calendarEvent->title, $calendarEvent->description ?? '');
        $customerId = $ticket->customer_id
            ?? $this->attendeeCustomerService->findCustomerId($calendarEvent->attendeeEmailAddresses ?? []);

        DB::transaction(function () use ($userId, $call, $calendarEvent, $title, $ticket, $customerId): void {
            if ($calendarEvent !== null) {
                $this->unbookedCallsWithoutTitle($userId)
                    ->where('external_id', $call->meetingCode)
                    ->whereIn('started_at', $call->sessions->pluck('startedAt'))
                    ->get()
                    ->each->delete();
            }

            foreach ($call->sessions as $session) {
                Event::firstOrCreate([
                    'source_id' => self::SOURCE_ID,
                    'external_id' => $call->meetingCode,
                    'user_id' => $userId,
                    'started_at' => $session->startedAt,
                ], [
                    'event_type_id' => self::EVENT_TYPE_MEETING_ATTENDED,
                    'title' => $title === null ? null : mb_substr($title, 0, 255),
                    'ticket_id' => $ticket?->id,
                    'ticket_number' => $ticket?->number,
                    'ticket_type' => $ticket?->type,
                    'customer_id' => $customerId,
                    'budget_id' => $ticket?->budget_id,
                    'ended_at' => $session->endedAt,
                    'meta_data' => $call->conferenceRecord === null ? null : ['conferenceRecord' => $call->conferenceRecord],
                ]);
            }
        });
    }
}
