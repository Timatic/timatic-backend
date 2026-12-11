<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\EventCreated;
use App\Integrations\Tickets\TicketService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;

class LookUpTicketOfEvent implements ShouldBeUnique, ShouldQueue
{
    public function __construct(private readonly TicketService $ticketService) {}

    public function shouldQueue(EventCreated $created): bool
    {
        $ticketNumber = $created->getEvent()->ticket_number;

        return $ticketNumber !== null && ! $this->ticketService->hasCachedTicket($ticketNumber);
    }

    public function uniqueId(EventCreated $created): string
    {
        return (string) $created->getEvent()->ticket_number;
    }

    public function handle(EventCreated $created): void
    {
        $this->ticketService->lookUpTicket((string) $created->getEvent()->ticket_number);
    }
}
