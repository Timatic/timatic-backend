<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Jobs;

use App\Integrations\Tickets\TicketService;
use Timatic\AzureDevOps\TicketProvider;

class ProcessWorkItemCommentWebhookJob extends ProcessWebhookJob
{
    public function handle(TicketService $ticketService): void
    {
        $fields = $this->resource()['fields'] ?? [];

        // System.ChangedBy reads "Display Name <name@example.com>"
        preg_match('/<([^>]+)>/', (string) ($fields['System.ChangedBy'] ?? ''), $matches);
        $user = $this->userForEmail($matches[1] ?? null);
        $workItemId = (int) ($this->resource()['id'] ?? 0);

        if ($user === null || $workItemId === 0) {
            return;
        }

        $body = trim(strip_tags((string) ($fields['System.History'] ?? '')));

        $this->createEvent(
            user: $user,
            eventTypeId: 'issue_commented',
            title: (string) ($fields['System.Title'] ?? ''),
            timestamp: $this->parseTimestamp($fields['System.ChangedDate'] ?? null),
            ticket: $ticketService->fetchTicketByKey(TicketProvider::KEY_PREFIX.$workItemId),
            externalId: 'work-item-comment:'.$workItemId.':'.($this->resource()['rev'] ?? ''),
            description: $body !== '' ? $body : null,
        );
    }
}
