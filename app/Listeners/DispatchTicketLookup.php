<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\EventCreated;
use App\Jobs\LookUpTicket;
use App\Models\Ticket;
use Illuminate\Support\Facades\Cache;

class DispatchTicketLookup
{
    private const int HOURS_BETWEEN_LOOKUPS = 1;

    public function handle(EventCreated $created): void
    {
        $ticketNumber = $created->getEvent()->ticket_number;

        if ($ticketNumber === null || Ticket::query()->where('number', $ticketNumber)->exists()) {
            return;
        }

        if (Cache::add('tickets.lookup.'.$ticketNumber, true, now()->addHours(self::HOURS_BETWEEN_LOOKUPS))) {
            LookUpTicket::dispatch($ticketNumber);
        }
    }
}
