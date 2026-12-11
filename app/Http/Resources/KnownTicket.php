<?php

namespace App\Http\Resources;

use App\Models\Ticket as TicketModel;
use Illuminate\Http\Request;

/**
 * @mixin TicketModel
 */
class KnownTicket extends JsonApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'number' => $this->number,
            'title' => $this->title,
            'ticketType' => $this->type,
        ];
    }

    public function toType(Request $request): string
    {
        return 'tickets';
    }

    public function toId(Request $request): string
    {
        return $this->external_id;
    }
}
