<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Entry;
use App\Models\Event;
use App\Models\SuggestionBlock;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PlannedSuggestionBlockProjector
{
    private const int MEETING_MARGIN_MINUTES = 30;

    /**
     * @param  Collection<int, Event>  $plannedEvents
     * @param  Collection<int, Event>  $observedEvents
     * @param  Collection<int, Activity>  $activities
     * @param  Collection<int, Entry>  $entries
     * @return Collection<int, SuggestionBlock>
     */
    public function project(Collection $plannedEvents, Collection $observedEvents, Collection $activities, Collection $entries, EventAttribution $attribution): Collection
    {
        /** @var Collection<int, SuggestionBlock> $blocks */
        $blocks = new Collection;
        $observedAndBookedTime = $activities->toBase()->concat($entries);

        $unattendedPlans = $plannedEvents
            ->reject(fn (Event $plan) => $this->isMeasuredByAttendedCall($plan, $observedEvents))
            ->sort(fn (Event $a, Event $b) => ((int) $a->eventType?->weight <=> (int) $b->eventType?->weight)
                ?: $a->effectiveStart()->getTimestamp() <=> $b->effectiveStart()->getTimestamp());

        foreach ($unattendedPlans as $plan) {
            $block = $this->blockOf($plan, $attribution);
            $otherPlansOfCustomer = $blocks->filter(fn (SuggestionBlock $other) => (string) $other->customer_id === (string) $block->customer_id);

            $blocks->push(...$block->cutAround($observedAndBookedTime->concat($otherPlansOfCustomer)));
        }

        return $blocks->each(fn (SuggestionBlock $block) => $block->roundToSlots());
    }

    /**
     * @param  Collection<int, Event>  $observedEvents
     */
    private function isMeasuredByAttendedCall(Event $plan, Collection $observedEvents): bool
    {
        $meetingCode = $plan->meta_data['meetingCode'] ?? null;

        return $meetingCode !== null && $observedEvents->contains(fn (Event $event) => $event->external_id === $meetingCode
            && $event->effectiveStart()->lte($plan->ended_at->copy()->addMinutes(self::MEETING_MARGIN_MINUTES))
            && $event->ended_at->gte($plan->effectiveStart()->copy()->subMinutes(self::MEETING_MARGIN_MINUTES)));
    }

    private function blockOf(Event $plan, EventAttribution $attribution): SuggestionBlock
    {
        $block = new SuggestionBlock;
        $block->source_id = $plan->source_id;
        $block->user_id = $plan->user_id;
        $block->customer_id = $attribution->customerId($plan);
        $block->budget_id = $attribution->budgetId($plan);
        $block->ticket_id = $plan->ticket_id;
        $block->ticket_number = $attribution->ticketNumber($plan);
        $block->ticket_type = $plan->ticket_type;
        $block->title = $plan->title;
        $block->description = $plan->description;
        $block->is_internal = $attribution->isInternal($plan);
        $block->started_at = Carbon::instance($plan->effectiveStart());
        $block->ended_at = $plan->ended_at->copy();
        $block->setRelation('events', new Collection([$plan]));

        return $block;
    }
}
