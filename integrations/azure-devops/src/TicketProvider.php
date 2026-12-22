<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps;

use App\DataTransferObjects\Ticket;
use App\DataTransferObjects\TicketAction;
use App\DataTransferObjects\TicketMapping;
use App\Integrations\Tickets\TicketProviderInterface;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Collection;
use Saloon\Exceptions\SaloonException;
use Saloon\Http\Request;
use Timatic\AzureDevOps\DataTransferObjects\AzureDevOpsComment;
use Timatic\AzureDevOps\DataTransferObjects\AzureDevOpsWorkItem;
use Timatic\AzureDevOps\Models\ProjectMapping;
use Timatic\AzureDevOps\Requests\GetWorkItemCommentsRequest;
use Timatic\AzureDevOps\Requests\GetWorkItemRequest;
use Timatic\AzureDevOps\Requests\GetWorkItemsRequest;
use Timatic\AzureDevOps\Requests\QueryWorkItemIdsRequest;

/**
 * Supplies work items as AB#123: Microsoft's own notation, since a work item id is a bare number unique within the organization.
 */
final class TicketProvider implements TicketProviderInterface
{
    public const string KEY_PREFIX = 'AB#';

    private const int SEARCH_LIMIT = 50;

    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config) {}

    /** @param array<string, mixed> $config */
    public static function fromConfig(array $config): static
    {
        return new self($config);
    }

    public static function ticketKeyPattern(): string
    {
        return 'AB#\d+';
    }

    /** Accepts AB#123 as well as the #123 and 123 people type in a search. */
    public static function workItemId(string $text): ?int
    {
        return preg_match('/^(?:AB)?#?(\d+)$/i', trim($text), $matches) === 1 ? (int) $matches[1] : null;
    }

    /** @return Collection<int, Ticket> */
    public function searchTickets(?Customer $customer, ?string $search = null, ?User $user = null): Collection
    {
        if (! $this->isConnected()) {
            return new Collection;
        }

        $workItemId = self::workItemId((string) $search);

        if ($workItemId !== null) {
            return (new Collection([$this->fetchTicketByKey(self::KEY_PREFIX.$workItemId)]))->filter()->values();
        }

        $projectNames = ProjectMapping::query()
            ->where('integration_id', $this->config['integration_id'] ?? 0)
            ->when($customer, fn ($query, Customer $customer) => $query->where('customer_id', $customer->id))
            ->pluck('project_name');

        if ($projectNames->isEmpty() || ($customer === null && blank($search) && $user === null)) {
            return new Collection;
        }

        $conditions = [
            '[System.TeamProject] IN ('.$projectNames->map(fn (string $name) => $this->quote($name))->implode(', ').')',
            "[System.State] NOT IN ('Closed', 'Done', 'Removed')",
        ];

        if (filled($search)) {
            $conditions[] = '[System.Title] CONTAINS '.$this->quote((string) $search);
        } elseif ($customer === null && $user !== null) {
            $conditions[] = '[System.AssignedTo] = '.$this->quote($user->email);
        }

        /** @var array<int, int> $ids */
        $ids = $this->send(new QueryWorkItemIdsRequest(
            'SELECT [System.Id] FROM WorkItems WHERE '.implode(' AND ', $conditions).' ORDER BY [System.ChangedDate] DESC',
            self::SEARCH_LIMIT,
        )) ?? [];

        if ($ids === []) {
            return new Collection;
        }

        /** @var array<int, AzureDevOpsWorkItem> $workItems */
        $workItems = $this->send(new GetWorkItemsRequest($ids)) ?? [];

        return collect($workItems)->map(fn (AzureDevOpsWorkItem $workItem) => $this->mapToTicket($workItem));
    }

    public function fetchTicketByKey(string $key): ?Ticket
    {
        $workItem = $this->fetchWorkItem($key);

        return $workItem === null ? null : $this->mapToTicket($workItem);
    }

    public function fetchTicketDetails(string $key): ?Ticket
    {
        $workItem = $this->fetchWorkItem($key);

        if ($workItem === null) {
            return null;
        }

        /** @var array<int, AzureDevOpsComment> $comments */
        $comments = $this->send(new GetWorkItemCommentsRequest($workItem->projectName, $workItem->id)) ?? [];

        return $this->mapToTicket($workItem, collect($comments)
            ->filter(fn (AzureDevOpsComment $comment) => $comment->text !== '')
            ->map(fn (AzureDevOpsComment $comment) => new TicketAction(
                id: 'comment-'.$comment->id,
                entryDate: $comment->createdAt,
                text: $comment->text,
                personDisplayName: $comment->authorName !== '' ? $comment->authorName : null,
                personEmail: $comment->authorEmail,
            ))
            ->sortBy(fn (TicketAction $action) => $action->entryDate->timestamp)
            ->values());
    }

    /** A work item id does not tell its project, so unlike a Jira key this asks Azure DevOps, as TOPdesk does. */
    public function findMappingByTicketKey(string $key): ?TicketMapping
    {
        $ticket = $this->fetchTicketByKey($key);

        return $ticket?->customer_id === null ? null : new TicketMapping($ticket->customer_id, $ticket->budget_id);
    }

    private function fetchWorkItem(string $key): ?AzureDevOpsWorkItem
    {
        $workItemId = preg_match('/^'.self::ticketKeyPattern().'$/i', $key) === 1 ? self::workItemId($key) : null;

        if ($workItemId === null || ! $this->isConnected()) {
            return null;
        }

        return $this->send(new GetWorkItemRequest($workItemId));
    }

    /** @param Collection<int, TicketAction> $actions */
    private function mapToTicket(AzureDevOpsWorkItem $workItem, ?Collection $actions = null): Ticket
    {
        $mapping = ProjectMapping::query()
            ->where('integration_id', $this->config['integration_id'] ?? 0)
            ->where('project_name', $workItem->projectName)
            ->first();

        $ticket = new Ticket(
            type: $workItem->type,
            id: self::KEY_PREFIX.$workItem->id,
            number: self::KEY_PREFIX.$workItem->id,
            title: $workItem->title,
            opened_at: $workItem->createdAt,
            closed_at: $workItem->closedAt,
            url: 'https://dev.azure.com/'.rawurlencode($this->organization()).'/'.rawurlencode($workItem->projectName).'/_workitems/edit/'.$workItem->id,
            actions: $actions ?? new Collection,
        );

        return $ticket->withMapping($mapping?->customer_id, $mapping?->budget_id);
    }

    /**
     * An unreachable Azure DevOps answers as if it knew nothing, so ticket search of the other integrations and incoming events go on.
     */
    private function send(Request $request): mixed
    {
        try {
            $response = $this->connector()->send($request);
        } catch (SaloonException) {
            return null;
        }

        return $response->failed() ? null : $response->dto();
    }

    private function quote(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    private function isConnected(): bool
    {
        return Connector::hasCredentials(ApiCredentials::forOrganization($this->organization()));
    }

    private function connector(): Connector
    {
        return new Connector(ApiCredentials::forOrganization($this->organization()));
    }

    private function organization(): string
    {
        return (string) ($this->config['organization'] ?? '');
    }
}
