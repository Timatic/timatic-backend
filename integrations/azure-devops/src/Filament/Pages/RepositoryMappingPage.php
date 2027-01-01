<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Filament\Pages;

use App\Filament\Resources\Integrations\IntegrationResource;
use App\Models\Budget;
use App\Models\Customer;
use App\Models\Integration;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Exceptions\SaloonException;
use Timatic\AzureDevOps\ApiCredentials;
use Timatic\AzureDevOps\Connector;
use Timatic\AzureDevOps\DataTransferObjects\AzureDevOpsRepository;
use Timatic\AzureDevOps\Models\RepositoryMapping;
use Timatic\AzureDevOps\Requests\GetRepositoriesRequest;

class RepositoryMappingPage extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = IntegrationResource::class;

    protected string $view = 'azure-devops::filament.pages.table-page';

    public static function getNavigationLabel(): string
    {
        return __('azure-devops::azure-devops.repository_mapping.nav_label');
    }

    public function getTitle(): string
    {
        return __('azure-devops::azure-devops.repository_mapping.page_title', ['title' => $this->getIntegration()->display_title]);
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        if ($this->hasCredentials() && ! RepositoryMapping::query()->where('integration_id', $this->getRecord()->getKey())->exists()) {
            $this->syncRepositories();
        }
    }

    public function table(Table $table): Table
    {
        if (! $this->hasCredentials()) {
            return $table
                ->query(RepositoryMapping::query()->whereNull('id'))
                ->columns([])
                ->emptyStateHeading(__('azure-devops::azure-devops.common.no_credentials_heading'))
                ->emptyStateDescription(__('azure-devops::azure-devops.common.no_credentials_description'))
                ->emptyStateIcon('heroicon-o-cog-6-tooth');
        }

        return $table
            ->query(RepositoryMapping::query()->where('integration_id', $this->getRecord()->getKey()))
            ->columns([
                TextColumn::make('project_name')->label(__('azure-devops::azure-devops.repository_mapping.column_project'))->searchable()->sortable(),
                TextColumn::make('repository_name')->label(__('azure-devops::azure-devops.repository_mapping.column_name'))->searchable()->sortable(),
                TextColumn::make('customer.name')->label(__('azure-devops::azure-devops.common.column_customer'))->placeholder(__('azure-devops::azure-devops.common.not_linked'))->sortable(),
                TextColumn::make('budget_id')
                    ->label(__('azure-devops::azure-devops.common.column_budget'))
                    ->placeholder(__('azure-devops::azure-devops.common.not_linked'))
                    ->formatStateUsing(fn ($state, RepositoryMapping $record) => $record->budget?->getTitle()),
            ])
            ->filters([
                Filter::make('without_customer')
                    ->label(__('azure-devops::azure-devops.common.filter_without_customer'))
                    ->query(fn (Builder $query) => $query->whereNull('customer_id')),
                Filter::make('without_budget')
                    ->label(__('azure-devops::azure-devops.common.filter_without_budget'))
                    ->default()
                    ->query(fn (Builder $query) => $query->whereNull('budget_id')),
            ])
            ->actions([
                Action::make('assign')
                    ->label(__('azure-devops::azure-devops.common.assign_action'))
                    ->icon('heroicon-o-link')
                    ->iconButton()
                    ->fillForm(fn (RepositoryMapping $record): array => $record->only(['customer_id', 'budget_id']))
                    ->schema($this->assignmentSchema())
                    ->action(fn (RepositoryMapping $record, array $data) => $record->update([
                        'customer_id' => $data['customer_id'] ?: null,
                        'budget_id' => $data['budget_id'] ?? null,
                    ])),
            ])
            ->recordAction('assign')
            ->bulkActions([
                BulkAction::make('assign')
                    ->label(__('azure-devops::azure-devops.common.assign_action'))
                    ->schema($this->assignmentSchema())
                    ->action(fn (Collection $records, array $data) => $records->each->update([
                        'customer_id' => $data['customer_id'] ?: null,
                        'budget_id' => $data['budget_id'] ?? null,
                    ]))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->heading(__('azure-devops::azure-devops.repository_mapping.table_heading'))
            ->description(fn (): ?string => $this->lastSyncedDescription())
            ->emptyStateHeading(__('azure-devops::azure-devops.repository_mapping.empty_heading'))
            ->emptyStateDescription(__('azure-devops::azure-devops.repository_mapping.empty_description'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label(__('azure-devops::azure-devops.common.action_refresh'))
                ->action(function (): void {
                    $this->syncRepositories();
                    $this->resetTable();
                }),
        ];
    }

    /** @return array<int, Select> */
    private function assignmentSchema(): array
    {
        return [
            Select::make('customer_id')
                ->label(__('azure-devops::azure-devops.common.customer_label'))
                ->options(fn () => Customer::orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->nullable()
                ->placeholder(__('azure-devops::azure-devops.common.no_customer'))
                ->live()
                // The budget of the previous customer would otherwise stay selected
                ->afterStateUpdated(fn ($set) => $set('budget_id', null)),
            Select::make('budget_id')
                ->label(__('azure-devops::azure-devops.common.budget_label'))
                ->options(fn ($get) => Budget::query()
                    ->where('customer_id', $get('customer_id'))
                    ->get()
                    ->mapWithKeys(fn (Budget $budget) => [$budget->id => $budget->getTitle()]))
                ->disabled(fn ($get): bool => blank($get('customer_id')))
                ->searchable()
                ->nullable()
                ->placeholder(__('azure-devops::azure-devops.common.no_budget')),
        ];
    }

    private function hasCredentials(): bool
    {
        return Connector::hasCredentials($this->credentials());
    }

    private function syncRepositories(): void
    {
        try {
            /** @var list<AzureDevOpsRepository> $repositories */
            $repositories = (new Connector($this->credentials()))->send(new GetRepositoriesRequest)->throw()->dto();
        } catch (SaloonException $exception) {
            Notification::make()
                ->title(__('azure-devops::azure-devops.common.sync_failed_title'))
                ->body($exception instanceof RequestException ? ($exception->getResponse()->json('message') ?? $exception->getMessage()) : $exception->getMessage())
                ->warning()
                ->send();

            return;
        }

        $integration = $this->getIntegration();

        foreach ($repositories as $repository) {
            if ($repository->isDisabled) {
                continue;
            }

            RepositoryMapping::updateOrCreate(
                ['integration_id' => $integration->id, 'repository_id' => $repository->id],
                ['project_name' => $repository->projectName, 'repository_name' => $repository->name],
            );
        }

        $integration->update(['config' => [...$integration->config, 'repositories_synced_at' => now()->timestamp]]);
    }

    private function lastSyncedDescription(): ?string
    {
        $syncedAt = $this->getIntegration()->config['repositories_synced_at'] ?? null;

        if ($syncedAt === null) {
            return null;
        }

        return __('azure-devops::azure-devops.common.last_synced', ['at' => CarbonImmutable::createFromTimestamp($syncedAt, config('timatic.preferred_timezone'))->format('d-m-Y H:i')]);
    }

    private function credentials(): ApiCredentials
    {
        return ApiCredentials::forOrganization((string) ($this->getIntegration()->config['organization'] ?? ''));
    }

    private function getIntegration(): Integration
    {
        /** @var Integration */
        return Integration::findOrFail($this->getRecord()->getKey());
    }
}
