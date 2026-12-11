<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Integrations\Tickets\TicketService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class LookUpTicket implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $ticketNumber,
    ) {}

    public function uniqueId(): string
    {
        return $this->ticketNumber;
    }

    public function handle(TicketService $ticketService): void
    {
        $ticketService->lookUpTicket($this->ticketNumber);
    }
}
