<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * @mixin \App\DataTransferObjects\ActiveUserTotal
 */
class ActiveUserTotal extends JsonApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'period' => $this->period,
            'activeUsers' => $this->activeUsers,
            'isClosed' => $this->isClosed,
        ];
    }

    public function toId(Request $request): string
    {
        return $this->period;
    }

    public function toType(Request $request): string
    {
        return 'activeUserTotals';
    }
}
