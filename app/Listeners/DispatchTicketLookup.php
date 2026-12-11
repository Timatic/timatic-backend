<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\EventCreated;
use App\Integrations\Tickets\TicketService;
use App\Jobs\LookUpTicket;

class DispatchTicketLookup
{
    public function __construct(private readonly TicketService $ticketService) {}

    public function handle(EventCreated $created): void
    {
        $ticketNumber = $created->getEvent()->ticket_number;

        if ($ticketNumber !== null && $this->ticketService->isWorthLookingUp($ticketNumber)) {
            LookUpTicket::dispatch($ticketNumber);
        }
    }
}
