<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps;

use App\Integrations\Git\GitProviderRegistry;
use App\Integrations\IntegrationTypeRegistry;
use App\Integrations\Suggestions\SuggestionProviderRegistry;
use App\Integrations\Tickets\TicketProviderRegistry;
use App\Models\Integration;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;
use Timatic\AzureDevOps\Filament\Pages\ProjectMappingPage;
use Timatic\AzureDevOps\Filament\Pages\RepositoryMappingPage;
use Timatic\AzureDevOps\Filament\Pages\SettingsPage;

class ServiceProvider extends BaseServiceProvider
{
    public const SOURCE_ID = 'azure-devops';

    public const INTEGRATION_TYPE = 'azure-devops';

    public function register(): void
    {
        $this->app->bind(ApiCredentials::class, fn (): ApiCredentials => ApiCredentials::forOrganization(
            (string) (Integration::query()->where('type', self::INTEGRATION_TYPE)->first()->config['organization'] ?? ''),
        ));

        $this->callAfterResolving(IntegrationTypeRegistry::class, function (IntegrationTypeRegistry $types): void {
            $types->register(self::INTEGRATION_TYPE, [
                'azure-devops.settings' => SettingsPage::class,
                'azure-devops.projects' => ProjectMappingPage::class,
                'azure-devops.repositories' => RepositoryMappingPage::class,
            ])->requiresConfig(['services.azure.client_id', 'services.azure.client_secret', 'services.azure.tenant']);
        });
    }

    public function boot(TicketProviderRegistry $ticketProviders, SuggestionProviderRegistry $suggestionProviders, GitProviderRegistry $gitProviders): void
    {
        $ticketProviders->register(self::INTEGRATION_TYPE, TicketProvider::class);
        $suggestionProviders->register(self::INTEGRATION_TYPE, SuggestionProvider::class);
        $gitProviders->register(self::INTEGRATION_TYPE, GitProvider::class);
        $this->publishes([__DIR__.'/../resources/icons/azure-devops.svg' => public_path('icons/azure-devops.svg')], 'source-icons');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', self::INTEGRATION_TYPE);
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', self::INTEGRATION_TYPE);
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
