<?php

namespace App\Services;

use App\Models\EntrySuggestion;
use App\Models\SuggestionBlock;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class SuggestionProjector
{
    /**
     * @param  Collection<int, SuggestionBlock>  $blocks
     * @param  Collection<int, EntrySuggestion>  $dismissedSuggestions
     * @return Collection<int, EntrySuggestion>
     */
    public function project(Collection $blocks, Collection $dismissedSuggestions, CarbonInterface $date): Collection
    {
        return $this->buildSuggestions($blocks, $date)
            ->reject(fn (EntrySuggestion $suggestion) => $this->isDismissed($suggestion, $dismissedSuggestions))
            ->values();
    }

    /**
     * @param  Collection<int, SuggestionBlock>  $blocks
     * @return Collection<int, EntrySuggestion>
     */
    private function buildSuggestions(Collection $blocks, CarbonInterface $date): Collection
    {
        [$customerBlocks, $customerlessBlocks] = $blocks
            ->partition(fn (SuggestionBlock $block) => $block->customer_id !== null)
            ->all();

        $customerlessSuggestions = $customerlessBlocks->map(fn (SuggestionBlock $block) => $this->suggestionStartingWith($block, $date));

        $customerSuggestions = $customerBlocks
            ->groupBy('customer_id')
            ->flatMap(fn (Collection $blocksOfCustomer) => $this->chainIntoSuggestions($blocksOfCustomer, $date));

        return $this->mergeSuggestionsSharingAnEvent($customerlessSuggestions)->concat($customerSuggestions);
    }

    /**
     * An event split into several blocks (e.g. carved up by overlapping
     * work) must still end up in a single suggestion.
     *
     * @param  Collection<int, EntrySuggestion>  $suggestions
     * @return Collection<int, EntrySuggestion>
     */
    private function mergeSuggestionsSharingAnEvent(Collection $suggestions): Collection
    {
        return $suggestions->reduce(function (Collection $mergedSuggestions, EntrySuggestion $suggestion) {
            $eventIds = $suggestion->suggestionBlocks->flatMap->events->pluck('id');

            $suggestionSharingAnEvent = $mergedSuggestions->first(
                fn (EntrySuggestion $mergedSuggestion) => $mergedSuggestion->suggestionBlocks
                    ->flatMap->events
                    ->pluck('id')
                    ->intersect($eventIds)
                    ->isNotEmpty()
            );

            if ($suggestionSharingAnEvent === null) {
                $mergedSuggestions->push($suggestion);
            } else {
                $suggestion->suggestionBlocks->each(fn (SuggestionBlock $block) => $suggestionSharingAnEvent->addBlock($block));
            }

            return $mergedSuggestions;
        }, collect())->values();
    }

    /**
     * @param  Collection<int, SuggestionBlock>  $blocks
     * @return Collection<int, EntrySuggestion>
     */
    private function chainIntoSuggestions(Collection $blocks, CarbonInterface $date): Collection
    {
        $suggestions = collect();

        foreach ($blocks->sortBy('started_at') as $block) {
            $suggestion = $suggestions->first(fn (EntrySuggestion $suggestion) => $this->canChainOnto($block, $suggestion));

            if ($suggestion === null) {
                $suggestions->push($this->suggestionStartingWith($block, $date));
            } else {
                $suggestion->addBlock($block);
            }
        }

        return $suggestions;
    }

    private function suggestionStartingWith(SuggestionBlock $block, CarbonInterface $date): EntrySuggestion
    {
        $suggestion = new EntrySuggestion;
        $suggestion->date = $date->toDateString();
        $suggestion->addBlock($block);

        return $suggestion;
    }

    private function canChainOnto(SuggestionBlock $block, EntrySuggestion $suggestion): bool
    {
        return $suggestion->ticket_number === $block->ticket_number
            && $this->areCompatible($suggestion->budget_id, $block->budget_id)
            && $this->areCompatible($suggestion->is_internal, $block->is_internal);
    }

    /**
     * Two values are compatible for chaining when either is unset, or when
     * both are set and equal.
     */
    private function areCompatible(int|bool|null $a, int|bool|null $b): bool
    {
        return $a === null || $b === null || $a === $b;
    }

    /**
     * @param  Collection<int, EntrySuggestion>  $dismissedSuggestions
     */
    private function isDismissed(EntrySuggestion $suggestion, Collection $dismissedSuggestions): bool
    {
        return $dismissedSuggestions->contains(fn (EntrySuggestion $dismissed) => $dismissed->customer_id === $suggestion->customer_id
            && $dismissed->budget_id === $suggestion->budget_id
            && $dismissed->ticket_number === $suggestion->ticket_number
            && $dismissed->is_internal === $suggestion->is_internal);
    }
}
