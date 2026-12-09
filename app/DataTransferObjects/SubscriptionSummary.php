<?php

namespace App\DataTransferObjects;

use App\Enums\SubscriptionState;
use Carbon\CarbonImmutable;

/**
 * What every screen may know about the installation's subscription. The frontend shows the notice as a
 * banner; the billing details themselves stay behind the billing provider's own endpoints.
 */
readonly class SubscriptionSummary
{
    /**
     * @param  'info'|'warning'|'critical'|null  $noticeLevel
     */
    public function __construct(
        public SubscriptionState $state,
        public ?string $plan = null,
        public ?CarbonImmutable $trialEndsAt = null,
        public ?string $notice = null,
        public ?string $noticeLevel = null,
    ) {}
}
