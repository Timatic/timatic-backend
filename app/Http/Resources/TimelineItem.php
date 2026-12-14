<?php

namespace App\Http\Resources;

use App\DataTransferObjects\TicketAction;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @mixin TicketAction
 */
class TimelineItem extends JsonApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'kind' => $this->kind,
            'occurredAt' => $this->entryDate->toISOString(),
            'text' => $this->text,
            'personDisplayName' => $this->personDisplayName,
            'personEmail' => $this->personEmail,
            'isOwn' => $this->personEmail !== null
                && $request->user() instanceof User
                && strcasecmp($this->personEmail, $request->user()->email) === 0,
        ];
    }

    public function toType(Request $request): string
    {
        return 'timelineItems';
    }

    public function toId(Request $request): string
    {
        return $this->id;
    }
}
