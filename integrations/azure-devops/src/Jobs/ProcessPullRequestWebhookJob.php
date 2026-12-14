<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Jobs;

use App\Integrations\Tickets\TicketService;

class ProcessPullRequestWebhookJob extends ProcessWebhookJob
{
    public function handle(TicketService $ticketService): void
    {
        $pullRequest = $this->resource();
        $isMerged = ($this->payload['eventType'] ?? null) === 'git.pullrequest.merged';
        $user = $this->userForEmail($isMerged
            ? ($pullRequest['closedBy']['uniqueName'] ?? $pullRequest['createdBy']['uniqueName'] ?? null)
            : ($pullRequest['createdBy']['uniqueName'] ?? null));

        if ($user === null) {
            return;
        }

        $eventTypeId = $isMerged ? 'pr_merged' : 'pr_opened';
        $title = (string) ($pullRequest['title'] ?? '');
        $branchName = str_replace('refs/heads/', '', (string) ($pullRequest['sourceRefName'] ?? ''));

        $this->createEvent(
            user: $user,
            eventTypeId: $eventTypeId,
            title: $title,
            timestamp: $this->parseTimestamp($isMerged ? ($pullRequest['closedDate'] ?? null) : ($pullRequest['creationDate'] ?? null)),
            ticket: $this->findTicket($ticketService, ...array_filter([$title, (string) ($pullRequest['description'] ?? ''), $branchName])),
            externalId: 'pr:'.$eventTypeId.':'.($pullRequest['repository']['id'] ?? '').':'.($pullRequest['pullRequestId'] ?? ''),
        );
    }
}
