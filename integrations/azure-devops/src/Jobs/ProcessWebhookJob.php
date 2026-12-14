<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Jobs;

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
use Timatic\AzureDevOps\Models\RepositoryMapping;
use Timatic\AzureDevOps\ServiceProvider;
use Timatic\AzureDevOps\TicketProvider;

/**
 * Turns one service hook delivery into Timatic events; each event type has its own job.
 */
abstract class ProcessWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @param array<string, mixed> $payload */
    public function __construct(
        protected readonly array $payload,
        protected readonly ?RepositoryMapping $mapping,
    ) {}

    protected function createEvent(User $user, string $eventTypeId, string $title, Carbon $timestamp, ?Ticket $ticket, string $externalId, ?string $description = null): void
    {
        Event::firstOrCreate(['source_id' => ServiceProvider::SOURCE_ID, 'external_id' => $externalId], [
            'user_id' => $user->id,
            'event_type_id' => $eventTypeId,
            'customer_id' => $this->mapping->customer_id ?? $ticket?->customer_id,
            'budget_id' => $this->mapping->budget_id ?? $ticket?->budget_id,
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
        ]);
    }

    /** Azure Repos links a work item with a bare #123, so that is read as AB#123 too. */
    protected function findTicket(TicketService $ticketService, string ...$texts): ?Ticket
    {
        foreach ($ticketService->ticketKeyPatterns() as $pattern) {
            foreach ($texts as $text) {
                if (preg_match('/\b('.$pattern.')\b/i', $text, $matches)) {
                    $key = $matches[1];

                    return $ticketService->fetchTicketByKey(str_contains($key, '#') ? $key : strtoupper($key));
                }
            }
        }

        foreach ($texts as $text) {
            if (preg_match('/(?<![\w\/])#(\d+)\b/', $text, $matches)) {
                return $ticketService->fetchTicketByKey(TicketProvider::KEY_PREFIX.$matches[1]);
            }
        }

        return null;
    }

    /** In an Entra backed organization the unique name of an identity is its email address. */
    protected function userForEmail(mixed $email): ?User
    {
        if (! is_string($email) || ! str_contains($email, '@')) {
            return null;
        }

        $email = mb_strtolower($email);

        return GitCommitEmail::query()->where('email', $email)->first()->user
            ?? User::query()->where('email', $email)->first();
    }

    protected function parseTimestamp(mixed $timestamp): Carbon
    {
        return is_string($timestamp) ? Carbon::parse($timestamp)->utc() : Carbon::now()->utc();
    }

    /** @return array<string, mixed> */
    protected function resource(): array
    {
        return $this->payload['resource'] ?? [];
    }

    /**
     * The host is kept apart from the url, so work can later be linked and grouped per host.
     *
     * @return ?array{repository: string, repositoryUrl?: string, host?: string}
     */
    private function repositoryMetaData(): ?array
    {
        $repository = $this->resource()['repository'] ?? $this->resource()['pullRequest']['repository'] ?? null;

        if (! is_array($repository) || ! is_string($repository['name'] ?? null)) {
            return null;
        }

        $name = ($repository['project']['name'] ?? '') !== '' ? $repository['project']['name'].'/'.$repository['name'] : $repository['name'];
        $url = $repository['remoteUrl'] ?? null;

        return is_string($url)
            ? ['repository' => $name, 'repositoryUrl' => $url, 'host' => (string) parse_url($url, PHP_URL_HOST)]
            : ['repository' => $name];
    }
}
