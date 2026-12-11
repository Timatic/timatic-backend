<?php

namespace Timatic\Bitbucket\Jobs;

use App\DataTransferObjects\Ticket;
use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use App\Models\GitCommitEmail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Timatic\Bitbucket\Models\RepositoryMapping;
use Timatic\Bitbucket\ServiceProvider;

class ProcessWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var array<string, string> */
    private const array PR_EVENT_TYPE_MAP = [
        'pullrequest:comment_created' => 'pr_commented',
        'pullrequest:approved' => 'pr_approved',
        'pullrequest:changes_request_created' => 'pr_changes_requested',
        'pullrequest:fulfilled' => 'pr_merged',
        'pullrequest:rejected' => 'pr_declined',
    ];

    /** @param array<string, mixed> $payload */
    public function __construct(
        private readonly array $payload,
        private readonly ?RepositoryMapping $mapping,
        private readonly string $eventKey = 'repo:push',
    ) {}

    public function handle(TicketService $ticketService): void
    {
        if ($this->eventKey === 'repo:push') {
            $this->handlePush($ticketService);
        } elseif (isset(self::PR_EVENT_TYPE_MAP[$this->eventKey])) {
            $this->handlePullRequest($ticketService);
        }
    }

    private function handlePush(TicketService $ticketService): void
    {
        foreach ($this->payload['push']['changes'] ?? [] as $change) {
            $branchName = is_string($change['new']['name'] ?? null) ? $change['new']['name'] : null;
            $forced = (bool) ($change['forced'] ?? false);

            $knownCommits = [];
            foreach ($change['commits'] ?? [] as $commit) {
                if ($this->isDuplicateDelivery($commit)) {
                    continue;
                }

                if ($this->isKnownCommit($commit, $forced)) {
                    $knownCommits[] = $commit;

                    continue;
                }

                $this->createEventFromCommit($commit, $branchName, $ticketService);
            }

            if ($knownCommits !== []) {
                $this->createRebaseEvent($knownCommits, $branchName);
            }
        }
    }

    private function handlePullRequest(TicketService $ticketService): void
    {
        $accountId = $this->payload['actor']['account_id'] ?? null;

        if (! is_string($accountId)) {
            return;
        }

        $user = User::where('bitbucket_account_id', $accountId)->first();

        if ($user === null) {
            return;
        }

        $pullRequest = $this->payload['pullrequest'] ?? [];
        $title = (string) ($pullRequest['title'] ?? '');
        $branchName = is_string($pullRequest['source']['branch']['name'] ?? null)
            ? $pullRequest['source']['branch']['name']
            : null;
        $prId = $pullRequest['id'] ?? null;
        $eventTimestamp = $pullRequest['updated_on'] ?? $pullRequest['created_on'] ?? null;

        $this->createEvent(
            user: $user,
            eventTypeId: self::PR_EVENT_TYPE_MAP[$this->eventKey],
            title: $title,
            timestamp: Carbon::parse($eventTimestamp)->utc(),
            ticket: $this->findTicket($ticketService, ...array_filter([$title, $branchName])),
            externalId: $prId !== null && $eventTimestamp !== null
                ? $this->eventKey.':'.$prId.':'.$eventTimestamp
                : null,
        );
    }

    /** @param array<string, mixed> $commit */
    private function createEventFromCommit(array $commit, ?string $branchName, TicketService $ticketService): void
    {
        $user = $this->findCommitAuthor($commit['author']['raw'] ?? '');

        if ($user === null) {
            return;
        }

        $this->learnBitbucketAccountId($user, $commit);

        $date = $commit['date'] ?? null;

        if (! is_string($date)) {
            return;
        }

        $message = (string) ($commit['message'] ?? '');
        [$commitTitle, $commitDescription] = $this->splitCommitMessage($message);

        $this->createEvent(
            user: $user,
            eventTypeId: 'commit_created',
            title: $commitTitle,
            timestamp: Carbon::parse($date)->utc(),
            ticket: $this->findTicket($ticketService, ...array_filter([$message, $branchName])),
            description: $commitDescription,
            externalId: $this->commitExternalId($commit),
        );
    }

    private function createEvent(User $user, string $eventTypeId, string $title, Carbon $timestamp, ?Ticket $ticket, ?string $description = null, ?string $externalId = null): void
    {
        $customerId = $this->mapping->customer_id ?? $ticket?->customer_id;
        $budgetId = $this->mapping->budget_id ?? $ticket?->budget_id;

        $attributes = [
            'user_id' => $user->id,
            'source_id' => ServiceProvider::SOURCE_ID,
            'event_type_id' => $eventTypeId,
            'customer_id' => $customerId,
            'budget_id' => $budgetId,
            'title' => mb_substr($title, 0, 255),
            'description' => $description,
            'meta_data' => $this->repositoryMetaData(),
            // webhook events are point events: the moment is known but the lead-up isn't,
            // so started_at stays null and activity creation estimates the duration
            'started_at' => null,
            'ended_at' => $timestamp,
            'ticket_id' => $ticket?->id,
            'ticket_number' => $ticket?->number,
            'ticket_type' => $ticket?->type,
            'ticket_title' => $ticket === null ? null : mb_substr($ticket->title, 0, 255),
        ];

        if ($externalId !== null) {
            Event::firstOrCreate(['source_id' => ServiceProvider::SOURCE_ID, 'external_id' => $externalId], $attributes);

            return;
        }

        Event::create($attributes);
    }

    /**
     * The host is kept apart from the url, so work can later be linked and grouped per host.
     *
     * @return ?array{repository: string, repositoryUrl?: string, host?: string}
     */
    private function repositoryMetaData(): ?array
    {
        $repository = (string) ($this->payload['repository']['full_name'] ?? '');
        $url = $this->payload['repository']['links']['html']['href'] ?? null;

        if ($repository === '') {
            return null;
        }

        return is_string($url)
            ? ['repository' => $repository, 'repositoryUrl' => $url, 'host' => (string) parse_url($url, PHP_URL_HOST)]
            : ['repository' => $repository];
    }

    /** @param array<string, mixed> $commit */
    private function commitExternalId(array $commit): ?string
    {
        $repositoryFullName = (string) ($this->payload['repository']['full_name'] ?? '');
        $hash = (string) ($commit['hash'] ?? '');

        return $repositoryFullName !== '' && $hash !== '' ? $repositoryFullName.'@'.$hash : null;
    }

    /** @param array<string, mixed> $commit */
    private function isDuplicateDelivery(array $commit): bool
    {
        $externalId = $this->commitExternalId($commit);

        return $externalId !== null && Event::query()
            ->where('source_id', ServiceProvider::SOURCE_ID)
            ->where('external_id', $externalId)
            ->exists();
    }

    /**
     * A force-pushed commit may carry a rewritten committer date (e.g. after a `git rebase`),
     * so on forced pushes we match by title alone; on normal pushes we still require the date
     * to match, since recurring titles (e.g. "composer update") are otherwise legitimate new commits.
     *
     * @param  array<string, mixed>  $commit
     */
    private function isKnownCommit(array $commit, bool $forced): bool
    {
        $date = $commit['date'] ?? null;
        $user = $this->findCommitAuthor($commit['author']['raw'] ?? '');

        if ($user === null || ! is_string($date)) {
            return false;
        }

        [$commitTitle] = $this->splitCommitMessage((string) ($commit['message'] ?? ''));

        $timestamp = $forced ? null : Carbon::parse($date)->utc();

        return $this->eventExists($user, 'commit_created', $commitTitle, $timestamp);
    }

    /** @param non-empty-list<array<string, mixed>> $knownCommits */
    private function createRebaseEvent(array $knownCommits, ?string $branchName): void
    {
        $user = $this->findCommitAuthor($knownCommits[0]['author']['raw'] ?? '');

        if ($user === null) {
            return;
        }

        $timestamp = max(array_map(fn (array $commit) => Carbon::parse($commit['date'])->utc(), $knownCommits));

        $title = sprintf('Rebased %d commits on %s', count($knownCommits), $branchName ?? 'unknown branch');

        if ($this->eventExists($user, 'rebase', $title, $timestamp)) {
            return;
        }

        $this->createEvent(
            user: $user,
            eventTypeId: 'rebase',
            title: $title,
            timestamp: $timestamp,
            ticket: null,
        );
    }

    private function eventExists(User $user, string $eventTypeId, string $title, ?Carbon $timestamp): bool
    {
        return Event::query()
            ->where('user_id', $user->id)
            ->where('source_id', ServiceProvider::SOURCE_ID)
            ->where('event_type_id', $eventTypeId)
            ->where('title', mb_substr($title, 0, 255))
            ->when($timestamp !== null, fn ($query) => $query->where('ended_at', $timestamp))
            ->exists();
    }

    /** @return array{string, ?string} */
    private function splitCommitMessage(string $message): array
    {
        $lines = explode("\n", trim($message), 2);
        $title = trim($lines[0]);
        $description = isset($lines[1]) ? trim($lines[1]) : null;

        return [$title, $description ?: null];
    }

    /** @param array<string, mixed> $commit */
    private function learnBitbucketAccountId(User $user, array $commit): void
    {
        if ($user->bitbucket_account_id !== null) {
            return;
        }

        $accountId = $commit['author']['user']['account_id'] ?? null;

        if (is_string($accountId)) {
            $user->bitbucket_account_id = $accountId;
            $user->save();
        }
    }

    private function findTicket(TicketService $ticketService, string ...$texts): ?Ticket
    {
        foreach ($ticketService->ticketKeyPatterns() as $pattern) {
            foreach ($texts as $text) {
                if (preg_match('/\b('.$pattern.')\b/i', $text, $matches)) {
                    return $ticketService->fetchTicketByKey(strtoupper($matches[1]));
                }
            }
        }

        return null;
    }

    private function findCommitAuthor(string $rawAuthor): ?User
    {
        if (! preg_match('/<(.+?)>/', $rawAuthor, $matches)) {
            return null;
        }

        $email = mb_strtolower($matches[1]);

        return GitCommitEmail::query()->where('email', $email)->first()->user
            ?? User::query()->where('email', $email)->first();
    }
}
