<?php

namespace App\Http\Resources;

use Closure;
use Illuminate\Http\Request;

/**
 * @mixin \App\Models\EntrySuggestion
 */
class EntrySuggestion extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'entrySuggestions';
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'ticketId' => $this->ticket_id,
            'ticketNumber' => $this->ticket_number,
            'customerId' => $this->customer_id === null ? null : (string) $this->customer_id,
            'userId' => $this->user_id === null ? null : (string) $this->user_id,
            'date' => $this->date,
            'ticketType' => $this->ticket_type,
            'createdAt' => $this->created_at,
            'updatedAt' => $this->updated_at,
            'budgetId' => $this->budget_id,
            'minutesSpent' => $this->minutesSpent(),
        ];
    }

    /**
     * @return array<string, Closure(): ?Ticket>
     */
    public function toCustomRelationships(Request $request): array
    {
        return [
            'ticket' => fn () => $this->ticket === null ? null : Ticket::make($this->ticket->toDataTransferObject()),
        ];
    }

    /**
     * @var array<string, class-string>
     */
    public array $relationships = [
        'suggestionBlocks' => SuggestionBlock::class,
    ];
}
