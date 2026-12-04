<?php

namespace Timatic\Jira;

use App\DataTransferObjects\Ticket;
use App\DataTransferObjects\TicketAction;
use App\DataTransferObjects\TicketMapping;
use App\Integrations\Tickets\TicketProviderInterface;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Timatic\Jira\DataTransferObjects\JiraChangelogEntry;
use Timatic\Jira\DataTransferObjects\JiraComment;
use Timatic\Jira\DataTransferObjects\JiraIssue;
use Timatic\Jira\DataTransferObjects\JiraIssueDetails;
use Timatic\Jira\DataTransferObjects\JiraUser;
use Timatic\Jira\Models\ProjectMapping;
use Timatic\Jira\Requests\GetIssueRequest;
use Timatic\Jira\Requests\GetIssuesRequest;
use Timatic\Jira\Requests\GetUserRequest;

final class TicketProvider implements TicketProviderInterface
{
    /** @param array<string, mixed> $config */
    public function __construct(private array $config) {}

    /** @param array<string, mixed> $config */
    public static function fromConfig(array $config): static
    {
        return new self($config);
    }

    /**
     * @return Collection<int, Ticket>
     */
    public function searchTickets(?Customer $customer, ?string $search = null, ?User $user = null): Collection
    {
        if ($search === null || $search === '') {
            if ($customer !== null) {
                return $this->fetchEpicsByCustomer($customer);
            }

            return $this->fetchTicketsByUserHistory($user);
        }

        $isTicketKey = preg_match('/^[A-Z][A-Z0-9_]*-\d+$/i', $search) === 1;
        $jql = $isTicketKey
            ? 'key = "'.$this->escapeJqlString($search).'"'
            : 'text ~ "'.$this->escapeJqlString($search).'*"';

        if ($customer === null) {
            $hiddenProjectFilter = $this->hiddenProjectFilter(hideArchived: ! $isTicketKey);

            return $this->fetchIssuesByJql($hiddenProjectFilter === null ? $jql : $jql.' AND '.$hiddenProjectFilter);
        }

        $projectFilter = $this->customerProjectFilter($customer, includeArchived: $isTicketKey);

        return $projectFilter === null ? collect() : $this->fetchIssuesByJql($jql.' AND '.$projectFilter);
    }

    private function customerProjectFilter(Customer $customer, bool $includeArchived = false): ?string
    {
        if (! isset($this->config['integration_id'])) {
            return null;
        }

        $projectKeys = ProjectMapping::where('integration_id', $this->config['integration_id'])
            ->where('customer_id', $customer->id)
            ->unless($includeArchived, fn ($query) => $query->active())
            ->whereNotIn('project_key', $this->backboneProjectKeys())
            ->pluck('project_key');

        if ($projectKeys->isEmpty()) {
            return null;
        }

        return 'project in ('.$this->quoteProjectKeys($projectKeys).')';
    }

    /** Copies that Backbone Issue Sync mirrors from another Jira instance are never booked on, so they never show */
    private function hiddenProjectFilter(bool $hideArchived): ?string
    {
        $archivedProjectKeys = $hideArchived
            ? ProjectMapping::where('integration_id', $this->config['integration_id'] ?? null)->where('is_archived', true)->pluck('project_key')
            : collect();
        $hiddenProjectKeys = $archivedProjectKeys->merge($this->backboneProjectKeys())->unique()->values();

        return $hiddenProjectKeys->isEmpty() ? null : 'project not in ('.$this->quoteProjectKeys($hiddenProjectKeys).')';
    }

    /** @return array<int, string> */
    private function backboneProjectKeys(): array
    {
        return $this->config['backbone_project_keys'] ?? [];
    }

    /** @param Collection<int, string> $projectKeys */
    private function quoteProjectKeys(Collection $projectKeys): string
    {
        return $projectKeys->map(fn (string $key) => '"'.$this->escapeJqlString($key).'"')->implode(', ');
    }

    /** @return Collection<int, Ticket> */
    private function fetchTicketsByUserHistory(?User $user): Collection
    {
        if ($user === null) {
            return collect();
        }

        $accountId = $this->resolveJiraAccountId($user->email);

        if ($accountId === null) {
            return collect();
        }

        $hiddenProjectFilter = $this->hiddenProjectFilter(hideArchived: false);

        return $this->fetchIssuesByJql('reporter = "'.$this->escapeJqlString($accountId).'"'.($hiddenProjectFilter === null ? '' : ' AND '.$hiddenProjectFilter).' ORDER BY created DESC');
    }

    /** @return Collection<int, Ticket> */
    private function fetchEpicsByCustomer(Customer $customer): Collection
    {
        $projectFilter = $this->customerProjectFilter($customer);

        if ($projectFilter === null) {
            return collect();
        }

        $jql = $projectFilter.' AND issuetype = Epic AND statusCategory != Done ORDER BY created DESC';

        return $this->fetchIssuesByJql($jql);
    }

    public static function ticketKeyPattern(): string
    {
        $keys = ProjectMapping::active()
            ->pluck('project_key')
            ->map(fn ($key) => preg_quote($key, '/'))
            ->implode('|');

        return ($keys !== '' ? '(?:'.$keys.')' : '[A-Z]+').'-\d+';
    }

    public function fetchTicketByKey(string $key): ?Ticket
    {
        return $this->fetchIssuesByJql('key = "'.$this->escapeJqlString(strtoupper($key)).'"')->first();
    }

    public function fetchTicketDetails(string $key): ?Ticket
    {
        $response = $this->connector()?->send(new GetIssueRequest(strtoupper($key)));

        if ($response === null || $response->failed()) {
            return null;
        }

        /** @var JiraIssueDetails $issueDetails */
        $issueDetails = $response->dto();

        $projectKey = strtoupper(explode('-', $key)[0]);
        $mapping = ProjectMapping::where('project_key', $projectKey)->first();

        return $this->mapToTicket($issueDetails->issue, $this->mergeActions($issueDetails->comments, $issueDetails->statusChanges))
            ->withMapping($mapping?->customer_id, $mapping?->budget_id);
    }

    public function findMappingByTicketKey(string $key): ?TicketMapping
    {
        if (preg_match('/^([A-Z][A-Z0-9_]*)-\d+$/i', $key, $matches) !== 1) {
            return null;
        }

        $mapping = ProjectMapping::query()
            ->where('project_key', strtoupper($matches[1]))
            ->when(isset($this->config['integration_id']), fn ($query) => $query->where('integration_id', $this->config['integration_id']))
            ->active()
            ->first();

        if ($mapping?->customer_id === null) {
            return null;
        }

        return new TicketMapping($mapping->customer_id, $mapping->budget_id);
    }

    /** @return Collection<int, Ticket> */
    private function fetchIssuesByJql(string $jql): Collection
    {
        /** @var array<int, JiraIssue> $jiraIssues */
        $jiraIssues = $this->connector()?->send(new GetIssuesRequest($jql))->dto() ?? [];
        $issues = collect($jiraIssues);

        $mappings = ProjectMapping::query()
            ->whereIn('project_key', $issues->map(fn (JiraIssue $issue) => strtoupper(explode('-', $issue->key)[0]))->unique())
            ->when(isset($this->config['integration_id']), fn ($query) => $query->where('integration_id', $this->config['integration_id']))
            ->get()
            ->keyBy('project_key');

        return $issues->map(function (JiraIssue $issue) use ($mappings): Ticket {
            $mapping = $mappings->get(strtoupper(explode('-', $issue->key)[0]));

            return $this->mapToTicket($issue)->withMapping($mapping?->customer_id, $mapping?->budget_id);
        });
    }

    private function resolveJiraAccountId(string $email): ?string
    {
        $cacheKey = 'jira.account_id.'.md5($email);

        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        /** @var array<int, JiraUser> $users */
        $users = $this->connector()?->send(new GetUserRequest($email))->dto() ?? [];

        $matchingUser = collect($users)
            ->first(fn (JiraUser $u) => strcasecmp($u->emailAddress, $email) === 0);

        $accountId = $matchingUser?->accountId;

        if ($accountId !== null) {
            Cache::forever($cacheKey, $accountId);
        }

        return $accountId;
    }

    private function connector(): ?Connector
    {
        if (isset($this->config['integration_id'])) {
            $integration = Integration::find((int) $this->config['integration_id']);

            if ($integration) {
                $integration = app(OAuthService::class)->refreshIfExpired($integration);
                $this->config = [...($integration->config ?? []), 'integration_id' => $integration->id];
            }
        }

        if (! Connector::hasCredentials($this->config)) {
            return null;
        }

        return new Connector($this->config);
    }

    private function escapeJqlString(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
    }

    /** @param  Collection<int, TicketAction>  $actions */
    private function mapToTicket(JiraIssue $issue, Collection $actions = new Collection): Ticket
    {
        return new Ticket(
            type: $issue->issueType,
            id: $issue->key,
            number: $issue->key,
            title: $issue->summary,
            created_at: $issue->createdAt,
            closed_at: $issue->resolvedAt,
            url: ($this->config['cloud_url'] ?? '').'/browse/'.$issue->key,
            actions: $actions,
        );
    }

    /**
     * @param  Collection<int, JiraComment>  $comments
     * @param  Collection<int, JiraChangelogEntry>  $changelogEntries
     * @return Collection<int, TicketAction>
     */
    private function mergeActions(Collection $comments, Collection $changelogEntries): Collection
    {
        $commentActions = $comments->map(fn (JiraComment $comment) => new TicketAction(
            id: 'comment-'.$comment->id,
            entryDate: $comment->createdAt,
            text: $comment->body,
            personDisplayName: $comment->authorDisplayName ?: null,
            personEmail: $comment->authorEmail,
        ));

        $changelogActions = $changelogEntries->map(fn (JiraChangelogEntry $entry) => new TicketAction(
            id: 'changelog-'.$entry->id,
            entryDate: $entry->createdAt,
            text: "Status changed from '$entry->fromStatus' to '$entry->toStatus'",
            personDisplayName: $entry->authorDisplayName ?: null,
            personEmail: $entry->authorEmail,
            kind: 'statusChange',
        ));

        return $commentActions->merge($changelogActions)
            ->filter(fn (TicketAction $action) => $action->text !== '')
            ->sortBy(fn (TicketAction $action) => $action->entryDate->timestamp)
            ->values();
    }
}
