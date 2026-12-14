<?php

namespace Timatic\Rework\Filament\Pages;

use App\Filament\Resources\Integrations\IntegrationResource;
use App\Models\Integration;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Artisan;
use Saloon\Exceptions\Request\RequestException;
use Timatic\Rework\ApiKey;
use Timatic\Rework\Commands\SyncLeaveFromReworkCommand;
use Timatic\Rework\CompanyId;
use Timatic\Rework\Connector;
use Timatic\Rework\Exceptions\LeaveSyncMisconfiguredException;
use Timatic\Rework\Requests\GetUsersRequest;

/**
 * @property Schema $form
 */
class SettingsPage extends Page
{
    use InteractsWithRecord;

    protected static string $resource = IntegrationResource::class;

    protected string $view = 'rework::filament.pages.settings-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public function getTitle(): string
    {
        return $this->getIntegration()->display_title;
    }

    public static function getNavigationLabel(): string
    {
        return __('rework::rework.settings.nav_label');
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $config = $this->getIntegration()->config ?? [];

        $this->form->fill([
            'title' => $this->getIntegration()->title,
            'api_key' => $config['api_key'] ?? null,
            'company_id' => $config['company_id'] ?? null,
            'sync_leave_enabled' => $config['sync_leave_enabled'] ?? true,
        ]);
    }

    public function form(Schema $form): Schema
    {
        return $form->schema([
            TextInput::make('title')
                ->label('Titel integratie')
                ->autocomplete(false)
                ->helperText(__('integrations.title_helper')),

            TextInput::make('api_key')
                ->label('API sleutel')
                ->password()
                ->revealable()
                ->required()
                ->helperText('Bearer token voor authenticatie met de Rework API.'),

            TextInput::make('company_id')
                ->label('Bedrijfs-ID')
                ->required()
                ->helperText('Te vinden in de Rework URL: https://app.rework.nl/{company_id}/...'),

            Section::make('Verlof synchronisatie')
                ->schema([
                    Toggle::make('sync_leave_enabled')
                        ->label('Verlof automatisch synchroniseren')
                        ->helperText('Dagelijks om 07:00 worden goedgekeurde verlofaanvragen als entries aangemaakt.')
                        ->default(true),
                ]),
        ])->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                DeleteAction::make()
                    ->successRedirectUrl(IntegrationResource::getUrl('index')),
            ]),

            Action::make('syncLeave')
                ->label(__('rework::rework.settings.action_sync_leave'))
                ->visible(fn (): bool => filled($this->getIntegration()->config['api_key'] ?? null) && ($this->getIntegration()->config['sync_leave_enabled'] ?? true))
                ->schema([
                    DatePicker::make('from')
                        ->label(__('rework::rework.settings.field_sync_leave_from'))
                        ->default(today(config('timatic.preferred_timezone')))
                        ->maxDate(today(config('timatic.preferred_timezone')))
                        ->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        Artisan::call(SyncLeaveFromReworkCommand::class, ['--from' => $data['from']]);
                    } catch (RequestException) { // @phpstan-ignore catch.neverThrown (Artisan::call rethrows the exceptions of the command)
                        Notification::make()->title(__('rework::rework.settings.notification_credentials_rejected'))->danger()->send();

                        return;
                    } catch (LeaveSyncMisconfiguredException) { // @phpstan-ignore catch.neverThrown
                        Notification::make()->title(__('rework::rework.settings.notification_missing_leave_budget'))->danger()->send();

                        return;
                    }

                    Notification::make()->title(__('rework::rework.settings.notification_leave_synced'))->success()->send();
                }),

            Action::make('save')
                ->label('Opslaan')
                ->action(function (Action $action): void {
                    $data = $this->form->getState();

                    $connector = new Connector(new ApiKey($data['api_key']), new CompanyId($data['company_id']));

                    if ($connector->send(new GetUsersRequest)->failed()) {
                        Notification::make()->title(__('rework::rework.settings.notification_credentials_rejected'))->danger()->send();
                        $action->halt();
                    }

                    $config = array_merge($this->getIntegration()->config ?? [], [
                        'api_key' => $data['api_key'],
                        'company_id' => $data['company_id'],
                        'sync_leave_enabled' => (bool) ($data['sync_leave_enabled'] ?? true),
                    ]);

                    $this->getIntegration()->update([
                        'title' => $data['title'],
                        'config' => $config,
                    ]);

                    Notification::make()->title(__('rework::rework.settings.notification_saved'))->success()->send();
                }),
        ];
    }

    private function getIntegration(): Integration
    {
        /** @var Integration */
        return Integration::findOrFail($this->getRecord()->getKey());
    }
}
