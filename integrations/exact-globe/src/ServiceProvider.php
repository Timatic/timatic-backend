<?php

namespace Timatic\ExactGlobe;

use App\Integrations\Exports\ExportProviderRegistry;
use App\Integrations\IntegrationTypeRegistry;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;
use Timatic\ExactGlobe\Filament\Pages\LedgerMappingPage;
use Timatic\ExactGlobe\Filament\Pages\SettingsPage;

class ServiceProvider extends BaseServiceProvider
{
    public const INTEGRATION_TYPE = 'exact-globe';

    public function register(): void
    {
        $this->callAfterResolving(IntegrationTypeRegistry::class, function (IntegrationTypeRegistry $types): void {
            $types->register(self::INTEGRATION_TYPE, [
                'exact-globe.settings' => SettingsPage::class,
                'exact-globe.ledger-mapping' => LedgerMappingPage::class,
            ])->landingPage(fn (): string => LedgerMappingPage::class);
        });
    }

    public function boot(ExportProviderRegistry $exportProviders): void
    {
        $exportProviders->register(self::INTEGRATION_TYPE, ExportProvider::class);

        $this->loadViewsFrom(__DIR__.'/../resources/views', self::INTEGRATION_TYPE);
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', self::INTEGRATION_TYPE);
    }
}
