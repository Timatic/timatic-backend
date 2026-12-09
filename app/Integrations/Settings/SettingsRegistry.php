<?php

namespace App\Integrations\Settings;

use Closure;
use InvalidArgumentException;

/**
 * Lets a package add its own attribute to GET settings, which is how the frontend learns what an
 * installation has. The application's own settings always win over a registered attribute.
 */
class SettingsRegistry
{
    /** @var array<string, Closure(): mixed> */
    private array $resolvers = [];

    /**
     * @param  Closure(): mixed  $resolver  Called on every request, so the value is always current
     */
    public function register(string $attribute, Closure $resolver): void
    {
        if (isset($this->resolvers[$attribute])) {
            throw new InvalidArgumentException("Setting [{$attribute}] is already registered.");
        }

        $this->resolvers[$attribute] = $resolver;
    }

    /** @return array<string, mixed> */
    public function resolve(): array
    {
        return array_map(fn (Closure $resolver): mixed => $resolver(), $this->resolvers);
    }
}
