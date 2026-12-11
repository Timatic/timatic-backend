<?php

namespace App\Jobs;

use App\DataTransferObjects\PreviousSequenceBooking;
use App\DataTransferObjects\Ticket;
use App\Integrations\Tickets\TicketService;
use App\Models\Activity;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Queries\PreviousBookingsOfSequences;
use App\Services\ActivityProjector;
use App\Services\SuggestionProjector;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RebuildUserDay implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const int FOUND_TICKET_CACHE_HOURS = 24;

    private const int MISSING_TICKET_CACHE_HOURS = 1;

    public function __construct(
        public readonly int $userId,
        public readonly string $date,
    ) {}

    public function uniqueId(): string
    {
        return $this->userId.':'.$this->date;
    }

    public function handle(ActivityProjector $activityProjector, SuggestionProjector $suggestionProjector, TicketService $ticketService, DatabaseManager $db): void
    {
        $day = Carbon::parse($this->date, config('timatic.preferred_timezone'))->startOfDay();

        $events = Event::query()
            ->with('eventType')
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $day->copy()->addDay())
            ->get();

        $entries = Entry::query()
            ->where('user_id', $this->userId)
            ->where('started_at', '<', $day->copy()->addDay())
            ->where('ended_at', '>', $day)
            ->get();

        $dismissedSuggestions = EntrySuggestion::onlyTrashed()
            ->whereDoesntHave('entry')
            ->where('user_id', $this->userId)
            ->where('date', $day->toDateString())
            ->get();

        $activities = $activityProjector->project($events, $entries, $this->previousSequenceBookings($events));
        $this->completeTicketDetails($activities, $ticketService);
        $suggestions = $suggestionProjector->project($activities, $dismissedSuggestions, $day);

        $db->transaction(function () use ($activities, $suggestions, $day) {
            $this->deleteProjectedState($day);
            $this->saveProjectedState($activities, $suggestions);
        });
    }

    /**
     * @param  Collection<int, Event>  $events
     * @return Collection<int, PreviousSequenceBooking>
     */
    private function previousSequenceBookings(Collection $events): Collection
    {
        $eventsWithoutMapping = $events
            ->filter(fn (Event $event) => $event->customer_id === null || $event->budget_id === null)
            ->filter(fn (Event $event) => $event->external_id !== null);

        if ($eventsWithoutMapping->isEmpty()) {
            return new Collection;
        }

        return PreviousBookingsOfSequences::query($this->userId, $eventsWithoutMapping)
            ->get()
            ->map(fn (Entry $entry) => new PreviousSequenceBooking(
                sourceId: $entry->getAttribute('source_id'),
                externalId: $entry->getAttribute('external_id'),
                customerId: $entry->customer_id,
                budgetId: $entry->budget_id,
                isInternal: $entry->is_internal,
                startedAt: $entry->started_at,
            ))
            ->toBase();
    }

    /**
     * @param  Collection<int, Activity>  $activities
     */
    private function completeTicketDetails(Collection $activities, TicketService $ticketService): void
    {
        foreach ($activities as $activity) {
            $knowsItsTicket = $activity->ticket_id !== null && $activity->ticket_type !== null && $activity->ticket_title !== null;

            if ($activity->ticket_number === null || $knowsItsTicket) {
                continue;
            }

            try {
                $ticket = $this->lookUpTicket($ticketService, $activity->ticket_number);
            } catch (Throwable $exception) {
                report($exception);

                return;
            }

            if ($ticket === null) {
                continue;
            }

            $activity->ticket_id ??= $ticket->id;
            $activity->ticket_type ??= $ticket->type;
            $activity->ticket_title ??= mb_substr($ticket->title, 0, 255);
        }
    }

    private function lookUpTicket(TicketService $ticketService, string $ticketNumber): ?Ticket
    {
        $cacheKey = 'rebuild_user_day.ticket.'.$ticketNumber;
        $cached = Cache::get($cacheKey);

        if ($cached !== null) {
            return $cached ?: null;
        }

        $ticket = null;

        try {
            $ticket = $ticketService->fetchTicketByKey($ticketNumber);
        } finally {
            Cache::put($cacheKey, $ticket ?? false, now()->addHours($ticket === null ? self::MISSING_TICKET_CACHE_HOURS : self::FOUND_TICKET_CACHE_HOURS));
        }

        return $ticket;
    }

    private function deleteProjectedState(CarbonInterface $day): void
    {
        EntrySuggestion::query()
            ->where('user_id', $this->userId)
            ->where('date', $day->toDateString())
            ->whereDoesntHave('entry')
            ->whereNull('deleted_at')
            ->forceDelete();

        Activity::query()
            ->whereDoesntHave('entrySuggestion', fn ($query) => $query->withTrashed()->has('entry'))
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $day->copy()->addDay())
            ->delete();
    }

    /**
     * @param  Collection<int, Activity>  $activities
     * @param  Collection<int, EntrySuggestion>  $suggestions
     */
    private function saveProjectedState(Collection $activities, Collection $suggestions): void
    {
        $activities->each(function (Activity $activity) {
            $activity->save();
            $activity->events()->sync($activity->events->pluck('id'));
        });

        $suggestions->each(function (EntrySuggestion $suggestion) {
            $suggestion->save();
            Activity::whereKey($suggestion->activities->pluck('id'))
                ->update(['entry_suggestion_id' => $suggestion->id]);
        });
    }
}
