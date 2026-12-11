<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Integrations\Tickets\TicketService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class LookUpTicket implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $ticketNumber,
    ) {}

    public function handle(TicketService $ticketService): void
    {
        $ticketService->fetchTicketByKey($this->ticketNumber);
    }
}
