<?php

namespace App\Services;

use App\DataTransferObjects\PreviousSequenceBooking;
use App\Models\Event;
use Illuminate\Support\Collection;

class EventAttribution
{
    /**
     * @param  Collection<int, Event>  $plannedEvents
     * @param  Collection<int, PreviousSequenceBooking>  $previousSequenceBookings
     */
    public function __construct(
        private readonly Collection $plannedEvents,
        private readonly Collection $previousSequenceBookings,
    ) {}

    public function customerId(Event $event): ?string
    {
        return $event->customer_id ?? $this->previousBookingOf($event)?->customerId;
    }

    public function budgetId(Event $event): ?int
    {
        return $event->budget_id ?? $this->previousBookingForCustomerOf($event)?->budgetId;
    }

    public function ticketNumber(Event $event): ?string
    {
        return $this->ownTicketNumber($event) ?? $this->ticketNumberOfSurroundingPlan($event);
    }

    public function isInternal(Event $event): ?bool
    {
        if ($event->customer_id !== null) {
            return $event->is_internal;
        }

        $previousBooking = $this->previousBookingOf($event);

        return $previousBooking === null ? $event->is_internal : $previousBooking->isInternal;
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
            && (string) $customerId === (string) $this->customerId($plan)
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

    private function budgetsAreCompatible(?int $budgetId, ?int $otherBudgetId): bool
    {
        return $budgetId === null || $otherBudgetId === null || $budgetId === $otherBudgetId;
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
