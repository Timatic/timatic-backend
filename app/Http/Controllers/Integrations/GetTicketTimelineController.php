<?php

namespace App\Http\Controllers\Integrations;

use App\DataTransferObjects\TicketAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\TimelineItem;
use App\Integrations\Git\GitRepositoryService;
use App\Integrations\Tickets\TicketService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GetTicketTimelineController extends Controller
{
    public function __invoke(string $key, TicketService $ticketService, GitRepositoryService $gitRepositoryService): AnonymousResourceCollection
    {
        $ticket = $ticketService->fetchTicketDetails($key);

        abort_if($ticket === null, 404);

        return TimelineItem::collection(
            $ticket->actions
                ->concat($gitRepositoryService->findTicketActions($ticket->id))
                ->sortBy(fn (TicketAction $item) => $item->entryDate->timestamp)
                ->values()
        );
    }
}
