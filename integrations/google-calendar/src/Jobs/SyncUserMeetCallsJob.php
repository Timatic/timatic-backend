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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Exceptions\Request\Statuses\ForbiddenException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Timatic\GoogleCalendar\Connector;
use Timatic\GoogleCalendar\DataTransferObjects\AttendedCall;
use Timatic\GoogleCalendar\DataTransferObjects\CalendarEvent;
use Timatic\GoogleCalendar\DataTransferObjects\ConferenceRecord;
use Timatic\GoogleCalendar\DataTransferObjects\Participant;
use Timatic\GoogleCalendar\MeetConnector;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\GetSpaceRequest;
use Timatic\GoogleCalendar\Requests\ListConferenceRecordsRequest;
use Timatic\GoogleCalendar\Requests\ListEventsRequest;
use Timatic\GoogleCalendar\Requests\ListParticipantSessionsRequest;
use Timatic\GoogleCalendar\Requests\ListParticipantsRequest;
use Timatic\GoogleCalendar\Services\AttendeeCustomerService;

class SyncUserMeetCallsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const SOURCE_ID = 'google_meet';

    public const EVENT_TYPE_MEETING_ATTENDED = 'meeting_attended';

    private const LOOKBACK_HOURS = 24;

    private const MARGIN_MINUTES = 30;

    public int $tries = 3;

    public int $backoff = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        private readonly GoogleMeetConnection $meetConnection,
        private readonly ?CarbonImmutable $since = null,
    ) {}

    public function handle(OAuthService $oauthService, TicketService $ticketService, AttendeeCustomerService $attendeeCustomerService): void
    {
        $connection = $oauthService->refreshIfExpired($this->meetConnection);

        if ($connection === null) {
            return;
        }

        $connector = new MeetConnector((string) $connection->access_token);
        $endedSince = $this->since ?? CarbonImmutable::now()->subHours(self::LOOKBACK_HOURS);

        try {
            $conferenceRecords = $connector->paginate(new ListConferenceRecordsRequest($endedSince))->collect()->collect();
        } catch (RequestException $exception) {
            if (! $this->isAccessRefused($exception)) {
                throw $exception;
            }

            $connection->delete();

            return;
        }

        $userId = (int) $connection->user_id;

        $storedConferenceRecords = Event::query()
            ->where('source_id', self::SOURCE_ID)
            ->where('user_id', $userId)
            ->whereIn('meta_data->conferenceRecord', $conferenceRecords->pluck('name'))
            ->pluck('meta_data')
            ->pluck('conferenceRecord');

        $newConferenceRecords = $conferenceRecords->whereNotIn('name', $storedConferenceRecords);

        if ($newConferenceRecords->isEmpty()) {
            return;
        }

        $calendarEvents = $this->fetchCalendarEvents($oauthService, $userId, $endedSince);

        foreach ($newConferenceRecords as $conferenceRecord) {
            $call = $this->fetchAttendedCall($conferenceRecord, $connection, $connector);

            if ($call === null) {
                continue;
            }

            $calendarEvent = $this->findCalendarEvent($call, $calendarEvents);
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
    }

    private function fetchAttendedCall(ConferenceRecord $conferenceRecord, GoogleMeetConnection $connection, MeetConnector $connector): ?AttendedCall
    {
        try {
            $participants = $connector->paginate(new ListParticipantsRequest($conferenceRecord->name))->collect()->collect();
            $participant = $participants->first(fn (Participant $participant): bool => $participant->googleUserId === $connection->google_user_id);

            if ($participant === null) {
                return null;
            }

            $sessions = $connector->paginate(new ListParticipantSessionsRequest($participant->name))->collect()->collect();

            if ($sessions->isEmpty()) {
                return null;
            }

            $meetingCode = $connector->send(new GetSpaceRequest($conferenceRecord->spaceName))->throw()->dto()->meetingCode;
        } catch (ForbiddenException|NotFoundException $exception) {
            if (Cache::add("google_meet.refused.{$conferenceRecord->name}", true, now()->addHours(self::LOOKBACK_HOURS))) {
                report($exception);
            }

            return null;
        }

        $otherParticipants = $participants->reject(fn (Participant $other): bool => $other === $participant);

        return new AttendedCall($meetingCode, $sessions, $conferenceRecord->name, $this->titleOf($otherParticipants));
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
    private function fetchCalendarEvents(OAuthService $oauthService, int $userId, CarbonImmutable $endedSince): Collection
    {
        $connection = GoogleCalendarConnection::query()->where('user_id', $userId)->first();
        $connection = $connection === null ? null : $oauthService->refreshIfExpired($connection);

        if ($connection === null) {
            return new Collection;
        }

        return new Connector((string) $connection->access_token)->send(new ListEventsRequest(
            endingAfter: $endedSince->subMinutes(self::MARGIN_MINUTES),
            startingBefore: CarbonImmutable::now()->addMinutes(self::MARGIN_MINUTES),
        ))->throw()->dto();
    }

    /** @param Collection<int, CalendarEvent> $calendarEvents */
    private function findCalendarEvent(AttendedCall $call, Collection $calendarEvents): ?CalendarEvent
    {
        return $calendarEvents
            ->filter(fn (CalendarEvent $calendarEvent): bool => $calendarEvent->meetingCode === $call->meetingCode)
            ->filter(fn (CalendarEvent $calendarEvent): bool => $calendarEvent->endedAt->gte($call->startedAt()->subMinutes(self::MARGIN_MINUTES))
                && $calendarEvent->startedAt->lte($call->endedAt()->addMinutes(self::MARGIN_MINUTES)))
            ->sortBy(fn (CalendarEvent $calendarEvent): float => abs($calendarEvent->startedAt->diffInSeconds($call->startedAt())))
            ->first();
    }

    private function isAccessRefused(RequestException $exception): bool
    {
        /** @var list<array{reason?: string}> $errorDetails */
        $errorDetails = $exception->getResponse()->json('error.details') ?? [];

        return $exception->getResponse()->status() === 401
            || in_array('ACCESS_TOKEN_SCOPE_INSUFFICIENT', array_column($errorDetails, 'reason'), true);
    }
}
