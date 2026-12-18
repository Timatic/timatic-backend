<?php

namespace App\Queries;

use App\DataTransferObjects\PreviousSequenceBooking;
use App\Models\Entry;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PreviousBookingsOfSequences
{
    /**
     * @param  Collection<int, Event>  $events
     * @return Collection<int, PreviousSequenceBooking>
     */
    public static function bookings(int $userId, Collection $events): Collection
    {
        $eventsOfSequences = $events->filter(fn (Event $event) => $event->external_id !== null);

        if ($eventsOfSequences->isEmpty()) {
            return new Collection;
        }

        return self::query($userId, $eventsOfSequences)
            ->get()
            ->map(fn (Entry $entry) => new PreviousSequenceBooking(
                sourceId: $entry->getAttribute('source_id'),
                externalId: $entry->getAttribute('external_id'),
                customerId: $entry->customer_id,
                budgetId: $entry->budget_id,
                ticketNumber: $entry->ticket_number,
                isInternal: $entry->is_internal,
                startedAt: $entry->started_at,
            ))
            ->toBase();
    }

    /**
     * Entries the user booked on suggestions containing an event of the same
     * sequence (source + external id) as one of the given events, latest first.
     *
     * @param  Collection<int, Event>  $events
     * @return Builder<Entry>
     */
    public static function query(int $userId, Collection $events): Builder
    {
        return Entry::query()
            ->select(['events.source_id', 'events.external_id', 'entries.customer_id', 'entries.budget_id', 'entries.ticket_number', 'entries.is_internal', 'entries.started_at'])
            ->join('suggestion_blocks', 'suggestion_blocks.entry_suggestion_id', '=', 'entries.entry_suggestion_id')
            ->join('event_suggestion_block', 'event_suggestion_block.suggestion_block_id', '=', 'suggestion_blocks.id')
            ->join('events', 'events.id', '=', 'event_suggestion_block.event_id')
            ->where('entries.user_id', $userId)
            ->where(function (Builder $query) use ($events) {
                foreach ($events as $event) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('events.source_id', $event->source_id)
                        ->where('events.external_id', $event->external_id));
                }
            })
            ->latest('entries.started_at');
    }
}
