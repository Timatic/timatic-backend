<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar;

use App\Integrations\IntegrationTypeRegistry;
use App\Integrations\Suggestions\SuggestionProviderRegistry;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;
use Timatic\GoogleCalendar\Commands\SyncGoogleCalendarCommand;
use Timatic\GoogleCalendar\Commands\SyncGoogleMeetCommand;
use Timatic\GoogleCalendar\Filament\Pages\MeetSettingsPage;
use Timatic\GoogleCalendar\Filament\Pages\SettingsPage;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;

class ServiceProvider extends BaseServiceProvider
{
    public const SOURCE_ID = 'google_calendar';

    public const EVENT_TYPE_CALENDAR_EVENT_STARTED = 'calendar_event_started';

    public function register(): void
    {
        $this->callAfterResolving(IntegrationTypeRegistry::class, function (IntegrationTypeRegistry $types): void {
            $types->register('google_calendar', [
                'google_calendar.settings' => SettingsPage::class,
            ])->requiresConfig(['google_calendar.client_id', 'google_calendar.client_secret', 'google_calendar.redirect']);

            $types->register('google_meet', [
                'google_meet.settings' => MeetSettingsPage::class,
            ])->requiresConfig(['google_calendar.client_id', 'google_calendar.client_secret', 'google_calendar.redirect']);
        });
    }

    public function boot(SuggestionProviderRegistry $suggestionProviders): void
    {
        $suggestionProviders->register('google_calendar', SuggestionProvider::class);
        $suggestionProviders->register('google_meet', MeetSuggestionProvider::class);
        $this->publishes([
            __DIR__.'/../resources/icons/google_calendar.svg' => public_path('icons/google_calendar.svg'),
            __DIR__.'/../resources/icons/google_meet.svg' => public_path('icons/google_meet.svg'),
        ], 'source-icons');

        $this->mergeConfigFrom(__DIR__.'/../config/google_calendar.php', 'google_calendar');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'google_calendar');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'google_calendar');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->commands([SyncGoogleCalendarCommand::class, SyncGoogleMeetCommand::class]);

        User::deleted(fn (User $user) => GoogleCalendarConnection::query()
            ->whereBelongsTo($user)
            ->get()
            ->each(fn (GoogleCalendarConnection $connection) => $this->app->make(OAuthService::class)->disconnect($connection)));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(SyncGoogleCalendarCommand::class)
                ->everyFifteenMinutes()
                ->onOneServer();

            $schedule->command(SyncGoogleMeetCommand::class)
                ->everyFifteenMinutes()
                ->onOneServer();
        });
    }
}
