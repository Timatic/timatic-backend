<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Jobs;

use App\Integrations\Tickets\TicketService;

class ProcessPushWebhookJob extends ProcessWebhookJob
{
    public function handle(TicketService $ticketService): void
    {
        $repositoryId = (string) ($this->resource()['repository']['id'] ?? '');

        if ($repositoryId === '') {
            return;
        }

        $branchName = $this->branchName();

        foreach ($this->resource()['commits'] ?? [] as $commit) {
            $user = $this->userForEmail($commit['author']['email'] ?? null);
            $commitId = (string) ($commit['commitId'] ?? '');

            if ($user === null || $commitId === '') {
                continue;
            }

            $message = trim((string) ($commit['comment'] ?? ''));
            [$title, $description] = array_pad(explode("\n", $message, 2), 2, null);

            $this->createEvent(
                user: $user,
                eventTypeId: 'commit_created',
                title: trim((string) $title),
                timestamp: $this->parseTimestamp($commit['author']['date'] ?? null),
                ticket: $this->findTicket($ticketService, ...array_filter([$message, $branchName])),
                externalId: $repositoryId.'@'.$commitId,
                description: filled($description) ? trim($description) : null,
            );
        }
    }

    private function branchName(): ?string
    {
        $ref = $this->resource()['refUpdates'][0]['name'] ?? null;

        return is_string($ref) && str_starts_with($ref, 'refs/heads/') ? substr($ref, strlen('refs/heads/')) : null;
    }
}
