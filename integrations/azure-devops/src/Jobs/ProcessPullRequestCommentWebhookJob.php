<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Jobs;

use App\Integrations\Tickets\TicketService;

class ProcessPullRequestCommentWebhookJob extends ProcessWebhookJob
{
    public function handle(TicketService $ticketService): void
    {
        $comment = $this->resource()['comment'] ?? [];
        $pullRequest = $this->resource()['pullRequest'] ?? [];
        $user = $this->userForEmail($comment['author']['uniqueName'] ?? null);

        // A system comment, such as a vote or a status change, has no author of its own
        if ($user === null || ($comment['commentType'] ?? 'text') !== 'text') {
            return;
        }

        $title = (string) ($pullRequest['title'] ?? '');
        $body = trim((string) ($comment['content'] ?? ''));
        $branchName = str_replace('refs/heads/', '', (string) ($pullRequest['sourceRefName'] ?? ''));

        $this->createEvent(
            user: $user,
            eventTypeId: 'pr_commented',
            title: $title,
            timestamp: $this->parseTimestamp($comment['publishedDate'] ?? null),
            ticket: $this->findTicket($ticketService, ...array_filter([$title, $branchName, $body])),
            externalId: 'pr-comment:'.($pullRequest['repository']['id'] ?? '').':'.($pullRequest['pullRequestId'] ?? '').':'.($comment['id'] ?? ''),
            description: $body !== '' ? $body : null,
        );
    }
}
