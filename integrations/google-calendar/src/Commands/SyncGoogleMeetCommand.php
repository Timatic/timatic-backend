<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Commands;

use App\Models\Event;
use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Saloon\Exceptions\Request\RequestException;
use Timatic\GoogleCalendar\DataTransferObjects\ConferenceRecord;
use Timatic\GoogleCalendar\Jobs\StoreMeetCallJob;
use Timatic\GoogleCalendar\MeetConnector;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;
use Timatic\GoogleCalendar\OAuthService;
use Timatic\GoogleCalendar\Requests\ListConferenceRecordsRequest;

class SyncGoogleMeetCommand extends Command
{
    private const LOOKBACK_HOURS = 24;

    protected $signature = 'google-meet:sync
                            {--since= : Fetch the calls that ended since this date, to recover suggestions a broken connection missed}
                            {--user= : Only fetch the calls of this user}';

    protected $description = 'Queue the attended Google Meet calls of all connected users that are not stored yet';

    public function handle(OAuthService $oauthService): void
    {
        if (Integration::query()->where('type', 'google_meet')->doesntExist()) {
            $this->info('The Google Meet integration is not set up, so nothing is synced.');

            return;
        }

        $endedSince = $this->option('since') === null
            ? CarbonImmutable::now()->subHours(self::LOOKBACK_HOURS)
            : CarbonImmutable::parse($this->option('since'));

        GoogleMeetConnection::query()
            ->when($this->option('user') !== null, fn (Builder $query): Builder => $query->where('user_id', (int) $this->option('user')))
            ->each(fn (GoogleMeetConnection $connection) => rescue(fn () => $this->queueNewCalls($oauthService, $connection, $endedSince)));
    }

    private function queueNewCalls(OAuthService $oauthService, GoogleMeetConnection $connection, CarbonImmutable $endedSince): void
    {
        $connection = $oauthService->refreshIfExpired($connection);

        if ($connection === null) {
            return;
        }

        try {
            $conferenceRecords = new MeetConnector((string) $connection->access_token)
                ->paginate(new ListConferenceRecordsRequest($endedSince))->collect()->collect();
        } catch (RequestException $exception) {
            if (! $this->isAccessRefused($exception)) {
                throw $exception;
            }

            $connection->delete();

            return;
        }

        $storedConferenceRecords = Event::query()
            ->where('source_id', StoreMeetCallJob::SOURCE_ID)
            ->where('user_id', $connection->user_id)
            ->whereIn('meta_data->conferenceRecord', $conferenceRecords->pluck('name'))
            ->pluck('meta_data')
            ->pluck('conferenceRecord');

        $conferenceRecords
            ->whereNotIn('name', $storedConferenceRecords)
            ->each(fn (ConferenceRecord $conferenceRecord) => StoreMeetCallJob::dispatch($connection, $conferenceRecord->name, $conferenceRecord->spaceName));
    }

    private function isAccessRefused(RequestException $exception): bool
    {
        /** @var list<array{reason?: string}> $errorDetails */
        $errorDetails = $exception->getResponse()->json('error.details') ?? [];

        return $exception->getResponse()->status() === 401
            || in_array('ACCESS_TOKEN_SCOPE_INSUFFICIENT', array_column($errorDetails, 'reason'), true);
    }
}
