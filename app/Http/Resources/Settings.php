<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * @mixin \App\DataTransferObjects\Settings
 */
class Settings extends JsonApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'defaultHourlyRate' => $this->defaultHourlyRate,
            'descriptionIsOptionalWithTicket' => $this->descriptionIsOptionalWithTicket,
            // Null on a self-hosted installation: the frontend then shows no subscription screens at all
            'subscription' => $this->subscription === null ? null : [
                'state' => $this->subscription->state->value,
                'plan' => $this->subscription->plan,
                'trialEndsAt' => $this->subscription->trialEndsAt?->toIso8601String(),
                'notice' => $this->subscription->notice,
                'noticeLevel' => $this->subscription->noticeLevel,
            ],
        ];
    }

    public function toType(Request $request): string
    {
        return 'settings';
    }

    public function toId(Request $request): string
    {
        return 'settings';
    }
}
