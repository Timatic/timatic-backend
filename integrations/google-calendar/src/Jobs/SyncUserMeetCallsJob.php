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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Exceptions\Request\Statuses\ForbiddenException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Timatic\GoogleCalendar\DataTransferObjects\AttendedCall;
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

        $userId = (int) $connection->user_id;

        $storedConferenceRecords = Event::query()
            ->where('source_id', MeetCallService::SOURCE_ID)
            ->where('user_id', $userId)
            ->whereIn('meta_data->conferenceRecord', $conferenceRecords->pluck('name'))
            ->pluck('meta_data')
            ->pluck('conferenceRecord');

        $newConferenceRecords = $conferenceRecords->whereNotIn('name', $storedConferenceRecords);

        if ($newConferenceRecords->isEmpty()) {
            return;
        }

        $calendarEvents = $meetCallService->fetchCalendarEvents($userId, $endedSince, CarbonImmutable::now());

        foreach ($newConferenceRecords as $conferenceRecord) {
            $call = $this->fetchAttendedCall($conferenceRecord, $connection, $connector);

            if ($call !== null) {
                $meetCallService->storeCall($userId, $call, $meetCallService->findCalendarEvent($call, $calendarEvents));
            }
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

        return new AttendedCall($meetingCode, $sessions, $conferenceRecord->name, $this->titleOf($participants->reject(fn (Participant $other): bool => $other === $participant)));
    }

    /** @param Collection<int, Participant> $others */
    private function titleOf(Collection $others): ?string
    {
        $names = $others->pluck('displayName')->filter()->unique();

        return $names->isEmpty()
            ? null
            : (string) __('google_calendar::google_meet.call_title', ['names' => $names->join(', ', __('google_calendar::google_meet.call_title_last_separator'))]);
    }

    private function isAccessRefused(RequestException $exception): bool
    {
        /** @var list<array{reason?: string}> $errorDetails */
        $errorDetails = $exception->getResponse()->json('error.details') ?? [];

        return $exception->getResponse()->status() === 401
            || in_array('ACCESS_TOKEN_SCOPE_INSUFFICIENT', array_column($errorDetails, 'reason'), true);
    }
}
