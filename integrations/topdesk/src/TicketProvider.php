<?php

namespace Timatic\Topdesk;

use App\DataTransferObjects\Ticket;
use App\DataTransferObjects\TicketAction;
use App\DataTransferObjects\TicketMapping;
use App\Integrations\Tickets\TicketProviderInterface;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Timatic\Topdesk\DataTransferObjects\TopdeskAction;
use Timatic\Topdesk\DataTransferObjects\TopdeskChange;
use Timatic\Topdesk\DataTransferObjects\TopdeskIncident;
use Timatic\Topdesk\Requests\GetChangeByNumberRequest;
use Timatic\Topdesk\Requests\GetChangeProgressTrailRequest;
use Timatic\Topdesk\Requests\GetChangesRequest;
use Timatic\Topdesk\Requests\GetIncidentActionsRequest;
use Timatic\Topdesk\Requests\GetIncidentByNumberRequest;
use Timatic\Topdesk\Requests\GetIncidentsRequest;
use Timatic\Topdesk\Services\FiqlBuilder;
use Timatic\Topdesk\Services\TopdeskBranchResolver;

/**
 * Supplies both TOPdesk incidents and changes, told apart by the number prefix configured for each.
 */
final class TicketProvider implements TicketProviderInterface
{
    private const MATCHES_NOTHING = '(?!)';

    public function __construct(
        private readonly Connector $connector,
        private readonly TopdeskBranchResolver $branchResolver,
        private readonly string $baseUrl,
    ) {}

    /** @param array<string, mixed> $config */
    public static function fromConfig(array $config): static
    {
        $connector = new Connector(new ApiCredentials(
            baseUrl: $config['base_url'] ?? '',
            username: $config['username'] ?? '',
            apiToken: $config['api_token'] ?? '',
        ));

        return new self(
            connector: $connector,
            branchResolver: new TopdeskBranchResolver(
                connector: $connector,
                integrationId: $config['integration_id'] ?? '',
                branchMatchField: $config['branch_match_field'] ?? 'clientReferenceNumber',
            ),
            baseUrl: $config['base_url'] ?? '',
        );
    }

    public static function ticketKeyPattern(): string
    {
        return '(?:'.self::incidentNumberPattern().')|(?:'.self::changeNumberPattern().')';
    }

    /** @return Collection<int, Ticket> */
    public function searchTickets(?Customer $customer, ?string $search = null, ?User $user = null): Collection
    {
        $branchId = null;

        if ($customer !== null) {
            $branchId = $this->branchResolver->resolveBranchId($customer);

            if (! $branchId) {
                return collect();
            }
        }

        return $this->searchIncidents($branchId, $search)->concat($this->searchChanges($branchId, $search));
    }

    public function fetchTicketByKey(string $key): ?Ticket
    {
        if (self::matches($key, self::incidentNumberPattern())) {
            $incident = $this->connector->send(new GetIncidentByNumberRequest($key))->dto();

            return $incident === null ? null : $this->mapIncident($incident);
        }

        if (self::matches($key, self::changeNumberPattern())) {
            $change = $this->connector->send(new GetChangeByNumberRequest($key))->dto();

            return $change === null ? null : $this->mapChange($change);
        }

        return null;
    }

    public function findMappingByTicketKey(string $key): ?TicketMapping
    {
        $customerId = $this->fetchTicketByKey($key)?->customer_id;

        return $customerId === null ? null : new TicketMapping($customerId, null);
    }

    public function fetchTicketDetails(string $key): ?Ticket
    {
        if (self::matches($key, self::incidentNumberPattern())) {
            $incident = $this->connector->send(new GetIncidentByNumberRequest($key))->dto();

            if ($incident === null) {
                return null;
            }

            /** @var array<int, TopdeskAction> $actions */
            $actions = $this->connector->send(new GetIncidentActionsRequest($key))->dto() ?? [];

            return $this->mapIncident($incident, $this->mapActions($actions));
        }

        if (self::matches($key, self::changeNumberPattern())) {
            $change = $this->connector->send(new GetChangeByNumberRequest($key))->dto();

            if ($change === null) {
                return null;
            }

            /** @var array<int, TopdeskAction> $actions */
            $actions = $this->connector->send(new GetChangeProgressTrailRequest($key))->dto() ?? [];

            return $this->mapChange($change, $this->mapActions($actions));
        }

        return null;
    }

    private static function incidentNumberPattern(): string
    {
        return self::numberPattern('incident_prefix');
    }

    private static function changeNumberPattern(): string
    {
        return self::numberPattern('change_prefix');
    }

    // Without a configured prefix TOPdesk claims no number, so it is never asked about unrelated text
    private static function numberPattern(string $prefixConfigKey): string
    {
        $prefix = Integration::where('type', 'topdesk')->first()?->config[$prefixConfigKey] ?? null;

        return filled($prefix) ? preg_quote($prefix, '/').'\s?\d+(?:\s\d+)*' : self::MATCHES_NOTHING;
    }

    private static function matches(string $key, string $pattern): bool
    {
        return preg_match('/^(?:'.$pattern.')$/i', $key) === 1;
    }

    /** @return Collection<int, Ticket> */
    private function searchIncidents(?string $branchId, ?string $search): Collection
    {
        $fiql = FiqlBuilder::build($branchId, $search, 'callerBranch.id', self::incidentNumberPattern());

        if ($fiql === null) {
            return collect();
        }

        /** @var array<int, TopdeskIncident> $incidents */
        $incidents = $this->connector->send(new GetIncidentsRequest($fiql))->dto() ?? [];

        return collect($incidents)->map(fn (TopdeskIncident $incident) => $this->toTicket('incident', $incident->id, $incident->number, $incident->briefDescription, $incident->creationDate, $incident->closedDate));
    }

    /** @return Collection<int, Ticket> */
    private function searchChanges(?string $branchId, ?string $search): Collection
    {
        $fiql = FiqlBuilder::build($branchId, $search, 'branch.id', self::changeNumberPattern());

        if ($fiql === null) {
            return collect();
        }

        /** @var array<int, TopdeskChange> $changes */
        $changes = $this->connector->send(new GetChangesRequest($fiql))->dto() ?? [];

        return collect($changes)->map(fn (TopdeskChange $change) => $this->toTicket('change', $change->id, $change->number, $change->briefDescription, $change->creationDate, $change->closedDate));
    }

    /** @param Collection<int, TicketAction>|null $actions */
    private function mapIncident(TopdeskIncident $incident, ?Collection $actions = null): Ticket
    {
        $customer = $this->branchResolver->customerForBranchId($incident->callerBranchId);

        return $this->toTicket('incident', $incident->id, $incident->number, $incident->briefDescription, $incident->creationDate, $incident->closedDate, $actions)
            ->withMapping($customer?->id, null);
    }

    /** @param Collection<int, TicketAction>|null $actions */
    private function mapChange(TopdeskChange $change, ?Collection $actions = null): Ticket
    {
        $customer = $this->branchResolver->customerForBranchId($change->branchId);

        return $this->toTicket('change', $change->id, $change->number, $change->briefDescription, $change->creationDate, $change->closedDate, $actions)
            ->withMapping($customer?->id, null);
    }

    /**
     * @param  array<int, TopdeskAction>  $actions
     * @return Collection<int, TicketAction>
     */
    private function mapActions(array $actions): Collection
    {
        return collect($actions)
            ->map(fn (TopdeskAction $action) => new TicketAction(
                id: $action->id,
                entryDate: $action->entryDate,
                text: $action->memoText,
                personDisplayName: $action->operatorName ?? $action->personName,
                personEmail: null,
            ))
            ->filter(fn (TicketAction $action) => $action->text !== '')
            ->values();
    }

    /** @param Collection<int, TicketAction>|null $actions */
    private function toTicket(string $type, string $id, string $number, string $title, CarbonImmutable $createdAt, ?CarbonImmutable $closedAt, ?Collection $actions = null): Ticket
    {
        return new Ticket(
            type: $type,
            id: $id,
            number: $number,
            title: $title,
            created_at: $createdAt,
            closed_at: $closedAt,
            url: rtrim($this->baseUrl, '/')."/tas/secure/{$type}?action=show&unid={$id}",
            actions: $actions ?? collect(),
        );
    }
}
