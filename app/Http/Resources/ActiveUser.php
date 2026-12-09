<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * @mixin \App\DataTransferObjects\ActiveUser
 */
class ActiveUser extends JsonApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'period' => $this->period,
            'userId' => (string) $this->userId,
            'firstActivityAt' => $this->firstActivityAt->toIso8601String(),
            'isClosed' => $this->isClosed,
        ];
    }

    public function toId(Request $request): string
    {
        return "{$this->period}-{$this->userId}";
    }

    public function toType(Request $request): string
    {
        return 'activeUsers';
    }
}
