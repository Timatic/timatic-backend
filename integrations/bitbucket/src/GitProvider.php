<?php

declare(strict_types=1);

namespace Timatic\Bitbucket;

use App\DataTransferObjects\GitRemote;
use App\DataTransferObjects\GitRepositoryMapping;
use App\DataTransferObjects\TicketAction;
use App\Enums\CommitEventType;
use App\Integrations\Git\GitProviderInterface;
use App\Models\Event;
use Illuminate\Support\Collection;
use Timatic\Bitbucket\Models\RepositoryMapping;

final class GitProvider implements GitProviderInterface
{
    private const array TICKET_TIMELINE_EVENT_TYPES = [CommitEventType::Created->value, CommitEventType::CreatedByAgent->value, 'pr_approved', 'pr_changes_requested', 'pr_commented', 'pr_merged', 'pr_declined'];

    /** @param array<string, mixed> $config */
    public function __construct(private array $config) {}

    /** @param array<string, mixed> $config */
    public static function fromConfig(array $config): static
    {
        return new self($config);
    }

    public static function hosts(): array
    {
        return ['bitbucket.org'];
    }

    public function findMappingByRemote(GitRemote $remote): ?GitRepositoryMapping
    {
        [$workspaceSlug, $repositorySlug] = explode('/', strtolower($remote->path), 2);

        $mapping = RepositoryMapping::query()
            ->where('integration_id', $this->config['integration_id'])
            ->whereRaw('lower(workspace_slug) = ?', [$workspaceSlug])
            ->whereRaw('lower(repository_slug) = ?', [$repositorySlug])
            ->active()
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
            ->map(function (Event $event): TicketAction {
                $isCommit = CommitEventType::tryFrom((string) $event->event_type_id) !== null;

                return new TicketAction(
                    id: 'event-'.$event->id,
                    entryDate: $event->ended_at->toImmutable(),
                    // A pull request event stores only the pull request's title, so name what happened to it.
                    text: $isCommit
                        ? (string) $event->title
                        : ($event->eventType->name ?? $event->event_type_id).': '.$event->title,
                    personDisplayName: $event->user?->full_name,
                    personEmail: $event->user?->email,
                    kind: $isCommit ? 'commit' : 'pullRequest',
                );
            });
    }
}
