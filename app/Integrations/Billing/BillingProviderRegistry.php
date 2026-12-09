<?php

namespace App\Integrations\Billing;

use App\DataTransferObjects\SubscriptionSummary;
use Illuminate\Contracts\Container\Container;
use LogicException;

class BillingProviderRegistry
{
    /** @var class-string<BillingProviderInterface>|null */
    private ?string $providerClass = null;

    public function __construct(private readonly Container $container) {}

    /**
     * An installation bills in one way only, so a second provider is a configuration mistake.
     *
     * @param  class-string<BillingProviderInterface>  $providerClass
     */
    public function register(string $providerClass): void
    {
        if ($this->providerClass !== null && $this->providerClass !== $providerClass) {
            throw new LogicException("A billing provider [{$this->providerClass}] is already registered.");
        }

        $this->providerClass = $providerClass;
    }

    public function provider(): ?BillingProviderInterface
    {
        if ($this->providerClass === null) {
            return null;
        }

        return $this->container->make($this->providerClass);
    }

    public function subscription(): ?SubscriptionSummary
    {
        return $this->provider()?->subscription();
    }

    public function allowsWrites(): bool
    {
        return $this->provider()?->allowsWrites() ?? true;
    }
}
