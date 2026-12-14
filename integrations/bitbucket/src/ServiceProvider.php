<?php

namespace Timatic\Bitbucket;

use App\Integrations\Git\GitProviderRegistry;
use App\Integrations\IntegrationTypeRegistry;
use App\Integrations\Suggestions\SuggestionProviderRegistry;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;
use Timatic\Bitbucket\Filament\Pages\RepositoryMappingPage;
use Timatic\Bitbucket\Filament\Pages\SettingsPage;

class ServiceProvider extends BaseServiceProvider
{
    public const SOURCE_ID = 'bitbucket';

    public function register(): void
    {
        $this->callAfterResolving(IntegrationTypeRegistry::class, function (IntegrationTypeRegistry $types): void {
            $types->register('bitbucket', [
                'bitbucket.settings' => SettingsPage::class,
                'bitbucket.repositories' => RepositoryMappingPage::class,
            ])->requiresConfig(['bitbucket.client_id', 'bitbucket.client_secret'])->landingPage(fn (): string => RepositoryMappingPage::class);
        });
    }

    public function boot(SuggestionProviderRegistry $suggestionProviders, GitProviderRegistry $gitProviders): void
    {
        $suggestionProviders->register('bitbucket', SuggestionProvider::class);
        $gitProviders->register('bitbucket', GitProvider::class);
        $this->publishes([__DIR__.'/../resources/icons/bitbucket.svg' => public_path('icons/bitbucket.svg')], 'source-icons');

        $this->mergeConfigFrom(__DIR__.'/../config/bitbucket.php', 'bitbucket');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'bitbucket');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'bitbucket');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
