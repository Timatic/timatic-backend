<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * @mixin \App\Models\SuggestionBlock
 */
class SuggestionBlock extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'suggestionBlocks';
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'sourceId' => $this->source_id,
            'customerId' => $this->customer_id === null ? null : (string) $this->customer_id,
            'ticketId' => $this->ticket_id,
            'entrySuggestionId' => $this->entry_suggestion_id,
            'startedAt' => $this->started_at,
            'endedAt' => $this->ended_at,
            'title' => $this->title,
            'description' => $this->description,
            'isInternal' => $this->is_internal,
            'createdAt' => $this->created_at,
            'updatedAt' => $this->updated_at,
        ];
    }

    /**
     * @var array<string, class-string>
     */
    public array $relationships = [
        'events' => Event::class,
    ];
}
