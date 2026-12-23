<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Http\Controllers;

use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redirect;
use Timatic\GoogleCalendar\Commands\SyncGoogleMeetCommand;
use Timatic\GoogleCalendar\Exceptions\GoogleConnectionFailedException;
use Timatic\GoogleCalendar\Jobs\SyncUserCalendarJob;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;
use Timatic\GoogleCalendar\OAuthService;

class CallbackController
{
    public function __construct(private readonly OAuthService $oauth) {}

    /**
     * A user who declines at Google comes back carrying an error rather than a code. That is an
     * answer, not a failure, so they are returned to the frontend with nothing connected. A failed
     * connect lands there too: a stale or replayed callback is answered by connecting again, not by
     * an error page. A fresh connection fills the past 30 days, so the user sees suggestions for
     * recent meetings right away instead of only those still to come.
     */
    #[ExcludeRouteFromDocs]
    public function __invoke(Request $request): RedirectResponse
    {
        if ($request->filled('code')) {
            try {
                $connection = $this->oauth->handleCallback(
                    $request->string('code')->toString(),
                    $request->string('state')->toString(),
                );

                $since = now()->subDays(30)->toImmutable();

                if ($connection instanceof GoogleCalendarConnection) {
                    SyncUserCalendarJob::dispatch($connection, $since);
                }

                if ($connection instanceof GoogleMeetConnection) {
                    Artisan::queue(SyncGoogleMeetCommand::class, ['--user' => $connection->user_id, '--since' => $since->toIso8601String()]);
                }
            } catch (GoogleConnectionFailedException $exception) {
                report($exception);
            }
        }

        return Redirect::away(rtrim((string) config('app.frontend_url'), '/').'/');
    }
}
