<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Filament\Pages;

use App\Filament\Resources\Integrations\IntegrationResource;
use App\Models\Integration;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Exceptions\SaloonException;
use Timatic\AzureDevOps\ApiCredentials;
use Timatic\AzureDevOps\Connector;
use Timatic\AzureDevOps\Http\Controllers\WebhookController;
use Timatic\AzureDevOps\Models\ProjectMapping;
use Timatic\AzureDevOps\Requests\CreateSubscriptionRequest;
use Timatic\AzureDevOps\Requests\DeleteSubscriptionRequest;

/**
 * @property Schema $form
 */
class SettingsPage extends Page
{
    use InteractsWithRecord;

    protected static string $resource = IntegrationResource::class;

    protected string $view = 'azure-devops::filament.pages.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('azure-devops::azure-devops.settings.nav_label');
    }

    public function getTitle(): string
    {
        return $this->getIntegration()->display_title;
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $integration = $this->getIntegration();

        $this->form->fill([
            'title' => $integration->title,
            'organization' => $integration->config['organization'] ?? null,
        ]);
    }

    public function form(Schema $form): Schema
    {
        return $form->schema([
            TextInput::make('title')
                ->label(__('azure-devops::azure-devops.settings.field_title'))
                ->autocomplete(false)
                ->helperText(__('integrations.title_helper')),

            Section::make(__('azure-devops::azure-devops.settings.section_connection'))
                ->description(__('azure-devops::azure-devops.settings.section_connection_description'))
                ->schema([
                    TextInput::make('organization')
                        ->label(__('azure-devops::azure-devops.settings.field_organization'))
                        ->prefix('https://dev.azure.com/')
                        ->helperText(__('azure-devops::azure-devops.settings.field_organization_helper'))
                        ->regex('/^[\w.-]+$/')
                        ->required(),
                ]),
        ])->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(fn () => $this->deleteServiceHooks())
                ->successRedirectUrl(IntegrationResource::getUrl('index')),

            Action::make('installServiceHooks')
                ->label(fn (): string => filled($this->getIntegration()->config['subscription_ids'] ?? null)
                    ? __('azure-devops::azure-devops.settings.action_reinstall_service_hooks')
                    : __('azure-devops::azure-devops.settings.action_install_service_hooks'))
                ->modalDescription(__('azure-devops::azure-devops.settings.install_service_hooks_description'))
                ->requiresConfirmation()
                ->color('gray')
                ->action(fn () => $this->installServiceHooks()),

            Action::make('save')
                ->label(__('azure-devops::azure-devops.settings.action_save'))
                ->action(function (): void {
                    $data = $this->form->getState();
                    $integration = $this->getIntegration();

                    $integration->update([
                        'title' => $data['title'],
                        'config' => array_merge($integration->config ?? [], ['organization' => $data['organization']]),
                    ]);

                    Notification::make()->title(__('azure-devops::azure-devops.settings.notification_saved'))->success()->send();
                }),
        ];
    }

    /**
     * Service hooks are subscribed per project and event type, the way Azure DevOps evaluates them.
     */
    private function installServiceHooks(): void
    {
        $integration = $this->getIntegration();
        $projectIds = ProjectMapping::query()->where('integration_id', $integration->id)->pluck('project_id');

        if ($projectIds->isEmpty()) {
            Notification::make()->title(__('azure-devops::azure-devops.settings.notification_no_projects'))->warning()->send();

            return;
        }

        $this->deleteServiceHooks();

        $integration->refresh();
        $secret = $integration->config['webhook_secret'] ?? Str::random(40);
        $url = rtrim((string) config('app.admin_url'), '/').'/integrations/azure-devops/webhook/'.$integration->id;
        $connector = $this->connector($integration);
        $subscriptionIds = [];
        $failure = null;

        try {
            foreach ($projectIds as $projectId) {
                foreach (array_keys(WebhookController::EVENT_TYPES) as $eventType) {
                    $subscriptionIds[] = $connector
                        ->send(new CreateSubscriptionRequest($projectId, $eventType, $url, WebhookController::SECRET_HEADER.':'.$secret))
                        ->throw()
                        ->dto()
                        ->id;
                }
            }
        } catch (RequestException $exception) {
            $failure = $exception->getResponse()->json('message') ?? $exception->getMessage();
        } catch (SaloonException $exception) {
            $failure = $exception->getMessage();
        }

        // The subscriptions made before a failure are kept, so the next attempt removes them first
        $integration->update(['config' => array_merge($integration->config ?? [], [
            'webhook_secret' => $secret,
            'subscription_ids' => $subscriptionIds,
        ])]);

        if ($failure !== null) {
            Notification::make()
                ->title(__('azure-devops::azure-devops.settings.notification_service_hooks_failed'))
                ->body($failure)
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title(trans_choice('azure-devops::azure-devops.settings.notification_service_hooks_installed', $projectIds->count()))
            ->success()
            ->send();
    }

    private function deleteServiceHooks(): void
    {
        $integration = $this->getIntegration();
        $connector = $this->connector($integration);

        foreach ($integration->config['subscription_ids'] ?? [] as $subscriptionId) {
            try {
                $connector->send(new DeleteSubscriptionRequest($subscriptionId));
            } catch (SaloonException) {
                // A subscription Azure DevOps cannot remove now must not keep the integration from being deleted
            }
        }

        $integration->update(['config' => Arr::except($integration->config ?? [], ['subscription_ids'])]);
    }

    private function connector(Integration $integration): Connector
    {
        return new Connector(ApiCredentials::forOrganization((string) ($integration->config['organization'] ?? '')));
    }

    private function getIntegration(): Integration
    {
        /** @var Integration */
        return Integration::findOrFail($this->getRecord()->getKey());
    }
}
