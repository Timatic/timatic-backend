<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Jobs;

use App\Integrations\Tickets\TicketService;

class ProcessPullRequestWebhookJob extends ProcessWebhookJob
{
    public function handle(TicketService $ticketService): void
    {
        $pullRequest = $this->resource();
        $isCreated = ($this->payload['eventType'] ?? null) === 'git.pullrequest.created';

        // An update fires for every push, vote and reviewer too; only a closing update is work worth recording
        $eventTypeId = match (true) {
            $isCreated => 'pr_opened',
            ($pullRequest['status'] ?? null) === 'completed' => 'pr_merged',
            ($pullRequest['status'] ?? null) === 'abandoned' => 'pr_declined',
            default => null,
        };

        $user = $this->userForEmail($isCreated
            ? ($pullRequest['createdBy']['uniqueName'] ?? null)
            : ($pullRequest['closedBy']['uniqueName'] ?? $pullRequest['createdBy']['uniqueName'] ?? null));

        if ($eventTypeId === null || $user === null) {
            return;
        }

        $title = (string) ($pullRequest['title'] ?? '');
        $branchName = str_replace('refs/heads/', '', (string) ($pullRequest['sourceRefName'] ?? ''));

        $this->createEvent(
            user: $user,
            eventTypeId: $eventTypeId,
            title: $title,
            timestamp: $this->parseTimestamp($isCreated ? ($pullRequest['creationDate'] ?? null) : ($pullRequest['closedDate'] ?? null)),
            ticket: $this->findTicket($ticketService, ...array_filter([$title, (string) ($pullRequest['description'] ?? ''), $branchName])),
            externalId: 'pr:'.$eventTypeId.':'.($pullRequest['repository']['id'] ?? '').':'.($pullRequest['pullRequestId'] ?? ''),
        );
    }
}
