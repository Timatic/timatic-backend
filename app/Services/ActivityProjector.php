<?php

namespace App\Services;

use App\DataTransferObjects\PreviousSequenceBooking;
use App\Models\Activity;
use App\Models\Entry;
use App\Models\Event;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Collection;

class ActivityProjector
{
    private const CHAIN_GAP_MINUTES = 15;

    private const MEETING_MARGIN_MINUTES = 30;

    /** @var Collection<int, Activity> */
    private Collection $activities;

    /** @var Collection<int, Entry> */
    private Collection $entries;

    /** @var Collection<int, PreviousSequenceBooking> */
    private Collection $previousSequenceBookings;

    /** @var Collection<int, Event> */
    private Collection $plannedEvents;

    public function __construct()
    {
        $this->activities = collect();
    }

    /**
     * @param  Collection<int, Event>  $events
     * @param  Collection<int, Entry>  $entries
     * @param  Collection<int, PreviousSequenceBooking>  $previousSequenceBookings
     * @return Collection<int, Activity>
     */
    public function project(Collection $events, Collection $entries, Collection $previousSequenceBookings = new Collection): Collection
    {
        $this->entries = $entries;
        $this->previousSequenceBookings = $previousSequenceBookings;

        $sorted = $events->sort(function (Event $a, Event $b) {
            return ((int) $a->eventType?->weight <=> (int) $b->eventType?->weight)
                ?: $a->effectiveStart()->getTimestamp() <=> $b->effectiveStart()->getTimestamp()
                ?: $a->ended_at->getTimestamp() <=> $b->ended_at->getTimestamp()
                ?: $a->id <=> $b->id;
        })->values();

        [$this->plannedEvents, $observedEvents] = $sorted->partition(fn (Event $event) => $event->eventType?->is_planned === true)->all();

        /** @var Collection<int, Event> $eventsWithoutActivity */
        $eventsWithoutActivity = collect();

        foreach ($observedEvents->reject(fn (Event $event) => $this->isAlreadyBooked($event)) as $event) {
            $customerId = $this->customerId($event);

            if ($customerId === null) {
                $this->createActivity($event);

                continue;
            }

            if ($this->ticketNumber($event) === null) {
                $match = $this->findChainableActivity($event,
                    fn (Activity $a) => $a->customer_id === $customerId
                        && $this->budgetsAreCompatible($a->budget_id, $this->budgetId($event))
                );

                if ($match) {
                    $this->appendEventToActivity($match, $event);
                } else {
                    $eventsWithoutActivity->push($event);
                }

                continue;
            }

            $match = $this->findChainableActivity($event,
                fn (Activity $a) => $a->customer_id === $customerId
                    && $a->ticket_number === $this->ticketNumber($event)
                    && $this->budgetsAreCompatible($a->budget_id, $this->budgetId($event))
            );

            if ($match) {
                $this->appendEventToActivity($match, $event);
            } else {
                $this->createActivity($event);
            }
        }

        foreach ($eventsWithoutActivity as $event) {
            $customerId = $this->customerId($event);
            $match = $this->findChainableActivity($event,
                fn (Activity $a) => $a->customer_id === $customerId
                    && $this->budgetsAreCompatible($a->budget_id, $this->budgetId($event))
            );

            if ($match) {
                $this->appendEventToActivity($match, $event);
            } else {
                $this->createActivity($event);
            }
        }

        foreach ($this->plannedEvents as $plan) {
            if (! $this->isAlreadyBooked($plan) && ! $this->isMeasuredByAttendedCall($plan, $observedEvents)) {
                $this->createActivity($plan);
            }
        }

        return $this->activities->each(fn (Activity $activity) => $activity->roundToSlots());
    }

    /**
     * @param  Collection<int, Event>  $observedEvents
     */
    private function isMeasuredByAttendedCall(Event $plannedEvent, Collection $observedEvents): bool
    {
        $meetingCode = $plannedEvent->meta_data['meetingCode'] ?? null;

        return $meetingCode !== null && $observedEvents->contains(fn (Event $event) => $event->external_id === $meetingCode
            && $event->effectiveStart()->lte($plannedEvent->ended_at->copy()->addMinutes(self::MEETING_MARGIN_MINUTES))
            && $event->ended_at->gte($plannedEvent->effectiveStart()->copy()->subMinutes(self::MEETING_MARGIN_MINUTES)));
    }

    private function createActivity(Event $event): void
    {
        $newActivity = $this->activityFromEvent($event);
        $newActivityPartsWithoutOverlap = $this->reduceOverlap($newActivity);

        if ($this->isPlanned($newActivity)) {
            $this->activities->push(...$newActivityPartsWithoutOverlap->filter(
                fn (Activity $part) => $part->started_at->diffInMinutes($part->ended_at) > Activity::SLOT_MINUTES,
            ));

            return;
        }

        $this->activities->push(...$newActivityPartsWithoutOverlap);

        foreach ($newActivityPartsWithoutOverlap as $part) {
            $this->mergeNeighbours($part);
        }

        // Fully covered, the event has no time of its own left, but it still underlines the work of
        // the same customer that covers it.
        $customerId = $this->customerId($event);

        if ($newActivityPartsWithoutOverlap->isEmpty() && $customerId !== null) {
            $this->activities
                ->filter(fn (Activity $activity) => $activity->customer_id === $customerId
                    && $activity->started_at->lt($event->ended_at)
                    && $activity->ended_at->gt($event->effectiveStart()))
                ->sortByDesc(fn (Activity $activity) => $activity->ticket_number === $newActivity->ticket_number)
                ->first()
                ?->events->push($event);
        }
    }

    /**
     * @return Collection<int, Activity>
     */
    private function reduceOverlap(Activity $activity): Collection
    {
        $entries = $this->isPlanned($activity)
            ? $this->entries
            : $this->entries->reject(fn (Entry $entry) => $this->isOtherCustomer($activity->customer_id, $entry->customer_id));

        return $activity->subtractOverlapWith(
            $entries,
            $this->activities->reject(fn (Activity $other) => $this->mayRunAlongside($activity, $other)),
        );
    }

    private function mayRunAlongside(Activity $activity, Activity $other): bool
    {
        return $this->isOtherCustomer($activity->customer_id, $other->customer_id)
            && (! $this->isPlanned($activity) || $this->isPlanned($other));
    }

    private function isPlanned(Activity $activity): bool
    {
        return $activity->events->every(fn (Event $event) => $event->eventType?->is_planned === true);
    }

    /**
     * Work for another customer runs alongside and does not interrupt the chain.
     *
     * @param  Closure(Activity): bool  $matches
     */
    private function findChainableActivity(Event $event, Closure $matches): ?Activity
    {
        $eventStart = $event->effectiveStart();
        $eventEnd = $event->ended_at->copy();
        $eventCustomerId = $this->customerId($event);
        $customerActivities = $this->activities
            ->reject(fn (Activity $a) => $this->isOtherCustomer($eventCustomerId, $a->customer_id));

        $precedingActivity = $customerActivities
            ->filter(fn (Activity $a) => $a->ended_at->isBefore($eventEnd)
                && $a->ended_at->copy()->addMinutes(self::CHAIN_GAP_MINUTES)->isAfter($eventStart)
            )
            ->sortBy('ended_at')
            ->last();

        if ($precedingActivity && $matches($precedingActivity)) {
            return $precedingActivity;
        }

        $followingActivity = $customerActivities
            ->filter(fn (Activity $a) => $a->started_at->isAfter($eventStart)
                && $a->started_at->copy()->subMinutes(self::CHAIN_GAP_MINUTES)->isBefore($eventEnd)
            )
            ->sortBy('started_at')
            ->first();

        if ($followingActivity && $matches($followingActivity)) {
            return $followingActivity;
        }

        return null;
    }

    private function activityFromEvent(Event $event): Activity
    {
        $activity = new Activity;
        $activity->source_id = $event->source_id;
        $activity->user_id = $event->user_id;
        $activity->budget_id = $this->budgetId($event);
        $activity->ticket_id = $event->ticket_id;
        $activity->ticket_number = $this->ticketNumber($event);
        $activity->ticket_type = $event->ticket_type;
        $activity->title = $event->title;
        $activity->description = $event->description;
        $activity->customer_id = $this->customerId($event);
        $activity->is_internal = $this->isInternal($event);
        $activity->started_at = Carbon::instance($event->effectiveStart());
        $activity->ended_at = $event->ended_at;
        $activity->setRelation('events', collect([$event]));

        return $activity;
    }

    private function appendEventToActivity(Activity $activity, Event $event): void
    {
        $activity->events->push($event);

        if ($activity->ticket_number === $this->ticketNumber($event)) {
            $activity->budget_id ??= $this->budgetId($event);
        }

        $timeOfEvent = $activity->replicate(except: ['started_at', 'ended_at']);
        $timeOfEvent->started_at = Carbon::instance($event->effectiveStart());
        $timeOfEvent->ended_at = $event->ended_at;
        $timeOfEvent->setRelation('events', collect([$event]));

        foreach ($this->reduceOverlap($timeOfEvent) as $partWithoutOverlap) {
            $this->activities->push($partWithoutOverlap);
            $this->mergeNeighbours($partWithoutOverlap);
        }
    }

    /**
     * Events are projected by weight before time, so a widened activity can come to lie next to
     * an earlier projected activity of the same work item; they are one piece of work.
     */
    private function mergeNeighbours(Activity $activity): void
    {
        while ($neighbour = $this->activities->first(fn (Activity $other) => $this->isMergeable($activity, $other))) {
            [$kept, $absorbed] = $this->activities->search($activity, true) < $this->activities->search($neighbour, true)
                ? [$activity, $neighbour]
                : [$neighbour, $activity];

            $kept->setRelation('events', $kept->events->concat($absorbed->events)->unique(null, true)->values());
            $kept->budget_id ??= $absorbed->budget_id;
            $kept->started_at = $kept->started_at->min($absorbed->started_at);
            $kept->ended_at = $kept->ended_at->max($absorbed->ended_at);
            $this->activities = $this->activities->reject(fn (Activity $other) => $other === $absorbed)->values();
            $activity = $kept;
        }
    }

    private function isMergeable(Activity $activity, Activity $other): bool
    {
        if ($other === $activity
            || $activity->customer_id === null
            || $other->customer_id !== $activity->customer_id
            || $other->ticket_number !== $activity->ticket_number
            || ! $this->budgetsAreCompatible($other->budget_id, $activity->budget_id)) {
            return false;
        }

        $gapStart = $activity->ended_at->min($other->ended_at);
        $gapEnd = $activity->started_at->max($other->started_at);

        if ($gapStart->copy()->addMinutes(self::CHAIN_GAP_MINUTES)->lte($gapEnd)) {
            return false;
        }

        $unionStart = $activity->started_at->min($other->started_at);
        $unionEnd = $activity->ended_at->max($other->ended_at);

        return ! $this->entries->contains(fn (Entry $entry) => ! $this->isOtherCustomer($activity->customer_id, $entry->customer_id)
            && $entry->started_at->lt($unionEnd) && $entry->ended_at->gt($unionStart))
            && ($gapEnd->lte($gapStart) || ! $this->activities->contains(fn (Activity $inBetweenActivity) => $inBetweenActivity !== $activity && $inBetweenActivity !== $other
                && ! $this->isOtherCustomer($activity->customer_id, $inBetweenActivity->customer_id)
                && $inBetweenActivity->started_at->lt($gapEnd) && $inBetweenActivity->ended_at->gt($gapStart)));
    }

    private function isAlreadyBooked(Event $event): bool
    {
        return $this->entries->contains(fn (Entry $entry) => collect($entry->entrySuggestion?->activities)
            ->contains(fn (Activity $booked) => $booked->events->contains('id', $event->id)));
    }

    private function budgetsAreCompatible(?int $budgetId, ?int $otherBudgetId): bool
    {
        return $budgetId === null || $otherBudgetId === null || $budgetId === $otherBudgetId;
    }

    private function isOtherCustomer(int|string|null $customerId, int|string|null $otherCustomerId): bool
    {
        return (string) $customerId !== (string) $otherCustomerId;
    }

    /**
     * An event without a mapping of its own is booked like the last entry on an
     * earlier occurrence of its sequence, e.g. the previous instance of a recurring
     * meeting. The event itself stays as it came in; only the activity learns.
     */
    private function customerId(Event $event): ?string
    {
        return $event->customer_id ?? $this->previousBookingOf($event)?->customerId;
    }

    private function budgetId(Event $event): ?int
    {
        return $event->budget_id ?? $this->previousBookingForCustomerOf($event)?->budgetId;
    }

    private function ticketNumber(Event $event): ?string
    {
        return $this->ownTicketNumber($event) ?? $this->ticketNumberOfSurroundingPlan($event);
    }

    private function ownTicketNumber(Event $event): ?string
    {
        return $event->ticket_number ?? $this->previousBookingForCustomerOf($event)?->ticketNumber;
    }

    private function ticketNumberOfSurroundingPlan(Event $event): ?string
    {
        $customerId = $this->customerId($event);

        if ($customerId === null || $event->eventType?->is_planned === true) {
            return null;
        }

        $plan = $this->plannedEvents->first(fn (Event $plan) => $this->ownTicketNumber($plan) !== null
            && ! $this->isOtherCustomer($customerId, $this->customerId($plan))
            && $this->budgetsAreCompatible($this->budgetId($event), $this->budgetId($plan))
            && $this->liesMostlyWithin($event, $plan));

        return $plan === null ? null : $this->ownTicketNumber($plan);
    }

    private function liesMostlyWithin(Event $event, Event $plan): bool
    {
        $start = $event->effectiveStart();
        $secondsWithinPlan = $start->max($plan->effectiveStart())->diffInSeconds($event->ended_at->min($plan->ended_at));

        return $secondsWithinPlan > $start->diffInSeconds($event->ended_at) / 2;
    }

    private function isInternal(Event $event): ?bool
    {
        if ($event->customer_id !== null) {
            return $event->is_internal;
        }

        $previousBooking = $this->previousBookingOf($event);

        return $previousBooking === null ? $event->is_internal : $previousBooking->isInternal;
    }

    private function previousBookingForCustomerOf(Event $event): ?PreviousSequenceBooking
    {
        $previousBooking = $this->previousBookingOf($event);

        return $previousBooking?->customerId === $this->customerId($event) ? $previousBooking : null;
    }

    private function previousBookingOf(Event $event): ?PreviousSequenceBooking
    {
        return $this->previousSequenceBookings
            ->where('sourceId', $event->source_id)
            ->where('externalId', $event->external_id)
            ->sortByDesc('startedAt')
            ->first();
    }
}
