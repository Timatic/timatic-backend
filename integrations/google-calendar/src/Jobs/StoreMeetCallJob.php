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
use Illuminate\Support\Collection;
use Timatic\GoogleCalendar\Connector;
use Timatic\GoogleCalendar\CustomerOfAttendees;
use Timatic\GoogleCalendar\DataTransferObjects\CalendarEvent;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;

/**
 * Turns a Meet call a user attended into an event. The extension only reports the meeting code and
 * the time in the call; what the call was about comes from the calendar item with that meeting code,
 * when the user connected their calendar and the item is theirs to share.
 */
class StoreMeetCallJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const SOURCE_ID = 'google_meet';

    public const EVENT_TYPE_MEETING_ATTENDED = 'meeting_attended';

    /** People join early and meetings run over, so the calendar item need not overlap the call. */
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

    public function handle(OAuthService $oauthService, TicketService $ticketService, CustomerOfAttendees $customerOfAttendees): void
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
            $ticket->customer_id ?? $customerOfAttendees->find($calendarEvent->attendeeEmailAddresses, $this->userId),
        );
    }

    /**
     * The calendar stayed out of reach. Having been in the call is a fact on its own, so it is kept
     * with the title the extension saw.
     */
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

        /** @var Collection<int, CalendarEvent> $calendarEvents */
        $calendarEvents = $response->throw()->dto();

        // A private item stays out of Timatic, as it does in the calendar sync.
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

    /**
     * The extension sends a call again when it never saw the answer, so the same call of the same
     * user is stored once.
     */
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
            'customer_id' => $customerId,
            'budget_id' => $ticket?->budget_id,
            'ended_at' => $this->endedAt,
        ]);
    }
}
