<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Jobs;

use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Timatic\GoogleCalendar\Connector;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;
use Timatic\GoogleCalendar\ServiceProvider;
use Timatic\GoogleCalendar\Services\AttendeeCustomerService;

class SyncUserCalendarJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** A user may disconnect between the job being queued and it running. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        private readonly GoogleCalendarConnection $calendarConnection,
        private readonly ?CarbonImmutable $since = null,
    ) {}

    public function handle(OAuthService $oauthService, TicketService $ticketService, AttendeeCustomerService $attendeeCustomerService): void
    {
        $connection = $oauthService->refreshIfExpired($this->calendarConnection);

        if ($connection === null) {
            return;
        }

        $startedAfter = $this->since ?? now()->subMinutes(ListEventsRequest::LOOKBACK_MINUTES);

        $response = new Connector((string) $connection->access_token)->send(new ListEventsRequest($startedAfter));

        // A refused token or scope can only be answered by connecting again, which needs the connection gone.
        if ($response->status() === 401 || $response->json('error.errors.0.reason') === 'insufficientPermissions') {
            $connection->delete();

            return;
        }

        if ($response->failed()) {
            return;
        }

        $calendarEvents = $response->dto();

        $unbookedStoredEvents = Event::query()
            ->where('source_id', ServiceProvider::SOURCE_ID)
            ->where('user_id', $connection->user_id)
            ->whereIn('meta_data->googleEventId', $calendarEvents->pluck('googleEventId'))
            ->whereDoesntHave('suggestionBlocks.entrySuggestion.entry')
            ->get();

        foreach ($calendarEvents as $calendarEvent) {
            if ($calendarEvent->isPrivate() || $calendarEvent->isDeclined) {
                continue;
            }

            $unbookedStoredEvents
                ->whereStrict('meta_data.googleEventId', $calendarEvent->googleEventId)
                ->reject(fn (Event $event): bool => $event->started_at?->eq($calendarEvent->startedAt) && $event->ended_at->eq($calendarEvent->endedAt))
                ->each->delete();

            if (! $calendarEvent->startedAt->between($startedAfter, now())) {
                continue;
            }

            $ticket = $ticketService->findTicketInText($calendarEvent->title, $calendarEvent->description ?? '');

            Event::firstOrCreate([
                'source_id' => ServiceProvider::SOURCE_ID,
                'external_id' => $calendarEvent->sequenceId(),
                'user_id' => $connection->user_id,
                'started_at' => $calendarEvent->startedAt,
            ], [
                'event_type_id' => ServiceProvider::EVENT_TYPE_CALENDAR_EVENT_STARTED,
                'title' => mb_substr($calendarEvent->title, 0, 255),
                'ticket_id' => $ticket?->id,
                'ticket_number' => $ticket?->number,
                'ticket_type' => $ticket?->type,
                'customer_id' => $ticket->customer_id
                    ?? $attendeeCustomerService->findCustomerId($calendarEvent->attendeeEmailAddresses),
                'budget_id' => $ticket?->budget_id,
                'ended_at' => $calendarEvent->endedAt,
                'meta_data' => [
                    'googleEventId' => $calendarEvent->googleEventId,
                    'meetingCode' => $calendarEvent->meetingCode,
                ],
            ]);
        }
    }
}
