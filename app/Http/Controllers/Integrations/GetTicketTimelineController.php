<?php

namespace App\Http\Controllers\Integrations;

use App\DataTransferObjects\TicketAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\TimelineItem;
use App\Integrations\Tickets\TicketService;
use App\Models\Event;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GetTicketTimelineController extends Controller
{
    public function __invoke(string $key, TicketService $ticketService): AnonymousResourceCollection
    {
        $ticket = $ticketService->fetchTicketDetails($key);

        abort_if($ticket === null, 404);

        // Every user's commits on the ticket, not only the viewer's: the timeline tells the ticket's story.
        $commits = Event::query()
            ->with('user')
            ->where('ticket_id', $ticket->id)
            ->where('event_type_id', 'commit_created')
            ->get()
            ->map(fn (Event $commit) => new TicketAction(
                id: 'commit-'.$commit->id,
                entryDate: $commit->ended_at->toImmutable(),
                text: (string) $commit->title,
                personDisplayName: $commit->user?->full_name,
                personEmail: $commit->user?->email,
                kind: 'commit',
            ));

        return TimelineItem::collection(
            $ticket->actions->concat($commits)->sortBy(fn (TicketAction $item) => $item->entryDate->timestamp)->values()
        );
    }
}
