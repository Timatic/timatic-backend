<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Jobs;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Exceptions\Request\Statuses\ForbiddenException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Timatic\GoogleCalendar\DataTransferObjects\ConferenceRecord;
use Timatic\GoogleCalendar\DataTransferObjects\Participant;
use Timatic\GoogleCalendar\MeetConnector;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\GetSpaceRequest;
use Timatic\GoogleCalendar\Requests\ListConferenceRecordsRequest;
use Timatic\GoogleCalendar\Requests\ListParticipantSessionsRequest;
use Timatic\GoogleCalendar\Requests\ListParticipantsRequest;
use Timatic\GoogleCalendar\Services\MeetCallService;

class SyncUserMeetCallsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const LOOKBACK_HOURS = 24;

    public int $tries = 3;

    public int $backoff = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        private readonly GoogleMeetConnection $meetConnection,
        private readonly ?CarbonImmutable $since = null,
    ) {}

    public function handle(OAuthService $oauthService, MeetCallService $meetCallService): void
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

        $storedConferenceRecords = Event::query()
            ->where('source_id', MeetCallService::SOURCE_ID)
            ->where('user_id', $connection->user_id)
            ->whereIn('meta_data->conferenceRecord', $conferenceRecords->pluck('name'))
            ->pluck('meta_data')
            ->pluck('conferenceRecord');

        foreach ($conferenceRecords->whereNotIn('name', $storedConferenceRecords) as $conferenceRecord) {
            try {
                $this->storeAttendance($conferenceRecord, $connection, $connector, $meetCallService);
            } catch (ForbiddenException|NotFoundException $exception) {
                report($exception);
            }
        }
    }

    private function storeAttendance(
        ConferenceRecord $conferenceRecord,
        GoogleMeetConnection $connection,
        MeetConnector $connector,
        MeetCallService $meetCallService,
    ): void {
        $participant = $connector->paginate(new ListParticipantsRequest($conferenceRecord->name))->collect()
            ->first(fn (Participant $participant): bool => $participant->googleUserId === $connection->google_user_id);

        if ($participant === null) {
            return;
        }

        $sessions = $connector->paginate(new ListParticipantSessionsRequest($participant->name))->collect()->collect();

        if ($sessions->isEmpty()) {
            return;
        }

        $meetingCode = $connector->send(new GetSpaceRequest($conferenceRecord->spaceName))->throw()->dto()->meetingCode;

        $calendarEvent = $meetCallService->findCalendarEvent(
            (int) $connection->user_id,
            $meetingCode,
            $sessions->min('startedAt'),
            $sessions->max('endedAt'),
        );

        foreach ($sessions as $session) {
            $meetCallService->storeCall(
                (int) $connection->user_id,
                $meetingCode,
                $session->startedAt,
                $session->endedAt,
                $calendarEvent,
                conferenceRecord: $conferenceRecord->name,
            );
        }
    }

    private function isAccessRefused(RequestException $exception): bool
    {
        /** @var list<array{reason?: string}> $errorDetails */
        $errorDetails = $exception->getResponse()->json('error.details') ?? [];

        return $exception->getResponse()->status() === 401
            || in_array('ACCESS_TOKEN_SCOPE_INSUFFICIENT', array_column($errorDetails, 'reason'), true);
    }
}
