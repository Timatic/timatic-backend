<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Jobs;

use App\DataTransferObjects\Ticket;
use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Timatic\GoogleCalendar\Connector;
use Timatic\GoogleCalendar\DataTransferObjects\CalendarEvent;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;
use Timatic\GoogleCalendar\Services\AttendeeCustomerService;

class StoreMeetCallJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const SOURCE_ID = 'google_meet';

    public const EVENT_TYPE_MEETING_ATTENDED = 'meeting_attended';

    private const MARGIN_MINUTES = 30;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        private readonly int $userId,
        private readonly string $meetingCode,
        private readonly ?string $title,
        private readonly CarbonImmutable $startedAt,
        private readonly CarbonImmutable $endedAt,
    ) {}

    public function handle(OAuthService $oauthService, TicketService $ticketService, AttendeeCustomerService $attendeeCustomerService): void
    {
        $calendarEvent = $this->findCalendarEvent($oauthService);

        if ($calendarEvent === null) {
            $this->storeEvent($this->title, null, null);

            return;
        }

        $ticket = $this->findTicket($ticketService, $calendarEvent->title, $calendarEvent->description ?? '');

        $this->storeEvent(
            $calendarEvent->title,
            $ticket,
            $ticket->customer_id ?? $attendeeCustomerService->findCustomerId($calendarEvent->attendeeEmailAddresses),
        );
    }

    public function failed(): void
    {
        $this->storeEvent($this->title, null, null);
    }

    private function findCalendarEvent(OAuthService $oauthService): ?CalendarEvent
    {
        $connection = GoogleCalendarConnection::query()->where('user_id', $this->userId)->first();

        if ($connection === null) {
            return null;
        }

        $connection = $oauthService->refreshIfExpired($connection);

        if ($connection === null) {
            return null;
        }

        $response = new Connector((string) $connection->access_token)->send(new ListEventsRequest(
            endingAfter: $this->startedAt->subMinutes(self::MARGIN_MINUTES),
            startingBefore: $this->endedAt->addMinutes(self::MARGIN_MINUTES),
        ));

        $calendarEvents = $response->throw()->dto();

        return $calendarEvents
            ->filter(fn (CalendarEvent $calendarEvent): bool => $calendarEvent->meetingCode === $this->meetingCode && ! $calendarEvent->isPrivate())
            ->sortBy(fn (CalendarEvent $calendarEvent): float => abs($calendarEvent->startedAt->diffInSeconds($this->startedAt)))
            ->first();
    }

    private function findTicket(TicketService $ticketService, string ...$texts): ?Ticket
    {
        foreach ($ticketService->ticketKeyPatterns() as $pattern) {
            foreach ($texts as $text) {
                if (preg_match('/\b('.$pattern.')\b/i', $text, $matches)) {
                    return $ticketService->fetchTicketByKey(strtoupper($matches[1]));
                }
            }
        }

        return null;
    }

    private function storeEvent(?string $title, ?Ticket $ticket, ?int $customerId): void
    {
        Event::firstOrCreate([
            'source_id' => self::SOURCE_ID,
            'external_id' => $this->meetingCode,
            'user_id' => $this->userId,
            'started_at' => $this->startedAt,
        ], [
            'event_type_id' => self::EVENT_TYPE_MEETING_ATTENDED,
            'title' => $title === null ? null : mb_substr($title, 0, 255),
            'ticket_id' => $ticket?->id,
            'ticket_number' => $ticket?->number,
            'ticket_type' => $ticket?->type,
            'ticket_title' => $ticket === null ? null : mb_substr($ticket->title, 0, 255),
            'customer_id' => $customerId,
            'budget_id' => $ticket?->budget_id,
            'ended_at' => $this->endedAt,
        ]);
    }
}
