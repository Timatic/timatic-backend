<?php

namespace App\Integrations\Billing;

use App\DataTransferObjects\SubscriptionSummary;

/**
 * Supplied by a hosted installation's billing package. A self-hosted installation registers none,
 * so it has no subscription and never becomes read-only.
 */
interface BillingProviderInterface
{
    public function subscription(): SubscriptionSummary;

    /**
     * False while the installation is read-only: data stays readable, nothing new is stored.
     */
    public function allowsWrites(): bool;
}
