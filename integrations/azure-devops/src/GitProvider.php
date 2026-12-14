<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps;

use App\DataTransferObjects\GitRemote;
use App\DataTransferObjects\GitRepositoryMapping;
use App\DataTransferObjects\TicketAction;
use App\Integrations\Git\GitProviderInterface;
use App\Models\Event;
use Illuminate\Support\Collection;
use Timatic\AzureDevOps\Models\RepositoryMapping;

final class GitProvider implements GitProviderInterface
{
    private const array TICKET_TIMELINE_EVENT_TYPES = ['commit_created', 'pr_opened', 'pr_approved', 'pr_commented', 'pr_merged', 'pr_declined'];

    /** @param array<string, mixed> $config */
    public function __construct(private array $config) {}

    /** @param array<string, mixed> $config */
    public static function fromConfig(array $config): static
    {
        return new self($config);
    }

    /** {org}.visualstudio.com remotes are left out: a host per organization does not fit a fixed list. */
    public static function hosts(): array
    {
        return ['dev.azure.com', 'ssh.dev.azure.com', 'vs-ssh.visualstudio.com'];
    }

    /**
     * Splits https://dev.azure.com/{org}/{project}/_git/{repo} and git@ssh.dev.azure.com:v3/{org}/{project}/{repo};
     * a repository named after its project leaves the project out of the https url.
     *
     * @return ?array{organization: string, project: string, repository: string}
     */
    public static function parseRemotePath(string $path): ?array
    {
        $segments = array_values(array_filter(array_map(rawurldecode(...), explode('/', $path)), fn (string $segment) => $segment !== ''));

        if (($segments[0] ?? null) === 'v3') {
            array_shift($segments);
        }

        $gitIndex = array_search('_git', $segments, true);

        if ($gitIndex !== false) {
            $repository = $segments[$gitIndex + 1] ?? null;
            $segments = match ($gitIndex) {
                1 => [$segments[0], $repository, $repository],
                2 => [$segments[0], $segments[1], $repository],
                default => [],
            };
        }

        if (count($segments) !== 3 || in_array(null, $segments, true)) {
            return null;
        }

        return ['organization' => $segments[0], 'project' => $segments[1], 'repository' => $segments[2]];
    }

    public function findMappingByRemote(GitRemote $remote): ?GitRepositoryMapping
    {
        $parts = self::parseRemotePath($remote->path);

        if ($parts === null || strcasecmp($parts['organization'], (string) ($this->config['organization'] ?? '')) !== 0) {
            return null;
        }

        $mapping = RepositoryMapping::query()
            ->where('integration_id', $this->config['integration_id'])
            ->whereRaw('lower(project_name) = ?', [mb_strtolower($parts['project'])])
            ->whereRaw('lower(repository_name) = ?', [mb_strtolower($parts['repository'])])
            ->first();

        if ($mapping?->customer_id === null) {
            return null;
        }

        return new GitRepositoryMapping($remote->name(), $mapping->customer_id, $mapping->budget_id);
    }

    /** @return Collection<int, TicketAction> */
    public function findTicketActions(string $ticketId): Collection
    {
        return Event::query()
            ->with(['user', 'eventType'])
            ->where('source_id', ServiceProvider::SOURCE_ID)
            ->where('ticket_id', $ticketId)
            ->whereIn('event_type_id', self::TICKET_TIMELINE_EVENT_TYPES)
            ->get()
            ->map(fn (Event $event) => new TicketAction(
                id: 'event-'.$event->id,
                entryDate: $event->ended_at->toImmutable(),
                // A pull request event stores only the pull request's title, so name what happened to it.
                text: $event->event_type_id === 'commit_created'
                    ? (string) $event->title
                    : ($event->eventType->name ?? $event->event_type_id).': '.$event->title,
                personDisplayName: $event->user?->full_name,
                personEmail: $event->user?->email,
                kind: $event->event_type_id === 'commit_created' ? 'commit' : 'pullRequest',
            ));
    }
}
