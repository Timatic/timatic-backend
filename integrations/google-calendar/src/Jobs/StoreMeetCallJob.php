<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Jobs;

use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Saloon\Exceptions\Request\Statuses\ForbiddenException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Timatic\GoogleCalendar\Connector;
use Timatic\GoogleCalendar\DataTransferObjects\AttendedCall;
use Timatic\GoogleCalendar\DataTransferObjects\CalendarEvent;
use Timatic\GoogleCalendar\DataTransferObjects\Participant;
use Timatic\GoogleCalendar\MeetConnector;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\GetSpaceRequest;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;
use Timatic\GoogleCalendar\Requests\ListParticipantSessionsRequest;
use Timatic\GoogleCalendar\Requests\ListParticipantsRequest;
use Timatic\GoogleCalendar\Services\AttendeeCustomerService;

class StoreMeetCallJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const SOURCE_ID = 'google_meet';

    public const EVENT_TYPE_MEETING_ATTENDED = 'meeting_attended';

    private const MARGIN_MINUTES = 30;

    public int $tries = 3;

    public int $backoff = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        private readonly GoogleMeetConnection $meetConnection,
        private readonly string $conferenceRecord,
        private readonly string $spaceName,
    ) {}

    public function handle(OAuthService $oauthService, TicketService $ticketService, AttendeeCustomerService $attendeeCustomerService): void
    {
        $connection = $oauthService->refreshIfExpired($this->meetConnection);
        $call = $connection === null ? null : $this->fetchAttendedCall($connection);

        if ($call === null) {
            return;
        }

        $userId = (int) $connection->user_id;
        $calendarEvent = $this->fetchCalendarEvents($oauthService, $userId, $call)
            ->filter(fn (CalendarEvent $calendarEvent): bool => $calendarEvent->meetingCode === $call->meetingCode)
            ->sortBy(fn (CalendarEvent $calendarEvent): float => abs($calendarEvent->startedAt->diffInSeconds($call->startedAt())))
            ->first();
        $publicCalendarEvent = $calendarEvent?->isPrivate() ? null : $calendarEvent;
        $ticket = $publicCalendarEvent === null
            ? null
            : $ticketService->findTicketInText($publicCalendarEvent->title, $publicCalendarEvent->description ?? '');
        $customerId = $ticket->customer_id
            ?? $attendeeCustomerService->findCustomerId($publicCalendarEvent->attendeeEmailAddresses ?? []);
        $title = $calendarEvent === null ? $call->title : $publicCalendarEvent?->title;

        DB::transaction(function () use ($userId, $call, $title, $ticket, $customerId): void {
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
                    'meta_data' => ['conferenceRecord' => $call->conferenceRecord],
                ]);
            }
        });
    }

    private function fetchAttendedCall(GoogleMeetConnection $connection): ?AttendedCall
    {
        $connector = new MeetConnector((string) $connection->access_token);

        try {
            $participants = $connector->paginate(new ListParticipantsRequest($this->conferenceRecord))->collect()->collect();
            $participant = $participants->first(fn (Participant $participant): bool => $participant->googleUserId === $connection->google_user_id);

            if ($participant === null) {
                return null;
            }

            $sessions = $connector->paginate(new ListParticipantSessionsRequest($participant->name))->collect()->collect();

            if ($sessions->isEmpty()) {
                return null;
            }

            $meetingCode = $connector->send(new GetSpaceRequest($this->spaceName))->throw()->dto()->meetingCode;
        } catch (ForbiddenException|NotFoundException $exception) {
            if (Cache::add("google_meet.refused.{$this->conferenceRecord}", true, now()->addDay())) {
                report($exception);
            }

            return null;
        }

        $otherParticipants = $participants->reject(fn (Participant $other): bool => $other === $participant);

        return new AttendedCall($meetingCode, $sessions, $this->conferenceRecord, $this->titleOf($otherParticipants));
    }

    /** @param Collection<int, Participant> $others */
    private function titleOf(Collection $others): ?string
    {
        $names = $others->pluck('displayName')->filter()->unique();

        if ($names->isEmpty()) {
            return null;
        }

        $lastSeparator = (string) __('google_calendar::google_meet.call_title_last_separator');

        return (string) __('google_calendar::google_meet.call_title', ['names' => $names->join(', ', $lastSeparator)]);
    }

    /** @return Collection<int, CalendarEvent> */
    private function fetchCalendarEvents(OAuthService $oauthService, int $userId, AttendedCall $call): Collection
    {
        $connection = GoogleCalendarConnection::query()->where('user_id', $userId)->first();
        $connection = $connection === null ? null : $oauthService->refreshIfExpired($connection);

        if ($connection === null) {
            return new Collection;
        }

        return new Connector((string) $connection->access_token)->send(new ListEventsRequest(
            endingAfter: $call->startedAt()->subMinutes(self::MARGIN_MINUTES),
            startingBefore: $call->endedAt()->addMinutes(self::MARGIN_MINUTES),
        ))->throw()->dto();
    }
}
