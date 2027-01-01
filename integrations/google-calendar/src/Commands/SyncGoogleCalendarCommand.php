<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Commands;

use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Timatic\GoogleCalendar\Jobs\SyncUserCalendarJob;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;

class SyncGoogleCalendarCommand extends Command
{
    protected $signature = 'google-calendar:sync
                            {--since= : Fetch the events that started since this date, to recover suggestions a broken connection missed}';

    protected $description = 'Sync Google Calendar events for all connected users';

    public function handle(): void
    {
        if (Integration::query()->where('type', 'google_calendar')->doesntExist()) {
            $this->info('The Google Calendar integration is not set up, so nothing is synced.');

            return;
        }

        $connections = GoogleCalendarConnection::all();
        $since = $this->option('since') === null ? null : CarbonImmutable::parse($this->option('since'));

        $this->info("Dispatching sync for {$connections->count()} connected user(s).");

        $connections->each(fn (GoogleCalendarConnection $connection) => SyncUserCalendarJob::dispatch($connection, $since));
    }
}
