<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Entry;
use App\Models\SuggestionBlock;
use Illuminate\Support\Collection;

class SuggestionBlockProjector
{
    /**
     * @param  Collection<int, Activity>  $activities
     * @param  Collection<int, Entry>  $entries
     * @return Collection<int, SuggestionBlock>
     */
    public function project(Collection $activities, Collection $entries): Collection
    {
        return $activities
            ->flatMap(fn (Activity $activity) => $this->blockOf($activity)->cutAround(
                $entries->filter(fn (Entry $entry) => $this->settlesTimeOf($entry, $activity))
            ))
            ->each(fn (SuggestionBlock $block) => $block->roundToSlots())
            ->values();
    }

    private function blockOf(Activity $activity): SuggestionBlock
    {
        $block = new SuggestionBlock;
        $block->source_id = $activity->source_id;
        $block->user_id = $activity->user_id;
        $block->customer_id = $activity->customer_id;
        $block->budget_id = $activity->budget_id;
        $block->ticket_id = $activity->ticket_id;
        $block->ticket_number = $activity->ticket_number;
        $block->ticket_type = $activity->ticket_type;
        $block->title = $activity->title;
        $block->description = $activity->description;
        $block->is_internal = $activity->is_internal;
        $block->started_at = $activity->started_at->copy();
        $block->ended_at = $activity->ended_at->copy();
        $block->setRelation('events', $activity->events);

        return $block;
    }

    private function settlesTimeOf(Entry $entry, Activity $activity): bool
    {
        return (string) $entry->customer_id === (string) $activity->customer_id
            || $this->isBookedOnAnEventOf($entry, $activity);
    }

    private function isBookedOnAnEventOf(Entry $entry, Activity $activity): bool
    {
        $bookedSuggestion = $entry->entrySuggestion;

        return $bookedSuggestion !== null && $bookedSuggestion->suggestionBlocks
            ->flatMap(fn (SuggestionBlock $block) => $block->events->pluck('id'))
            ->intersect($activity->events->pluck('id'))
            ->isNotEmpty();
    }
}
