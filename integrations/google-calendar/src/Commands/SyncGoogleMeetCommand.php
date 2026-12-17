<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Timatic\GoogleCalendar\Jobs\SyncUserMeetCallsJob;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;

class SyncGoogleMeetCommand extends Command
{
    protected $signature = 'google-meet:sync
                            {--since= : Fetch the calls that ended since this date, to recover suggestions a broken connection missed}';

    protected $description = 'Sync attended Google Meet calls for all connected users';

    public function handle(): void
    {
        $connections = GoogleMeetConnection::all();
        $since = $this->option('since') === null ? null : CarbonImmutable::parse($this->option('since'));

        $this->info("Dispatching sync for {$connections->count()} connected user(s).");

        $connections->each(fn (GoogleMeetConnection $connection) => SyncUserMeetCallsJob::dispatch($connection, $since));
    }
}
