<?php

namespace Timatic\Topdesk;

use App\Integrations\IntegrationTypeRegistry;
use App\Integrations\Suggestions\SuggestionProviderRegistry;
use App\Integrations\Tickets\TicketProviderRegistry;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;
use Timatic\Topdesk\Filament\Pages\SettingsPage;

class ServiceProvider extends BaseServiceProvider
{
    public const SOURCE_ID = 'topdesk';

    public const INTEGRATION_TYPE = 'topdesk';

    public function register(): void
    {
        $this->callAfterResolving(IntegrationTypeRegistry::class, function (IntegrationTypeRegistry $types): void {
            $types->register(self::INTEGRATION_TYPE, [
                'topdesk.settings' => SettingsPage::class,
            ]);
        });
    }

    public function boot(TicketProviderRegistry $ticketProviders, SuggestionProviderRegistry $suggestionProviders): void
    {
        $ticketProviders->register(self::INTEGRATION_TYPE, TicketProvider::class);
        $suggestionProviders->register(self::INTEGRATION_TYPE, SuggestionProvider::class);
        $this->publishes([__DIR__.'/../resources/icons/topdesk.svg' => public_path('icons/topdesk.svg')], 'source-icons');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', self::INTEGRATION_TYPE);
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', self::INTEGRATION_TYPE);
    }
}
