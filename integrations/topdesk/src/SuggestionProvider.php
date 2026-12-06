<?php

declare(strict_types=1);

namespace Timatic\Topdesk;

use App\Integrations\Suggestions\SuggestionProviderInterface;
use App\Models\Integration;
use App\Models\User;

class SuggestionProvider implements SuggestionProviderInterface
{
    public function sourceId(): string
    {
        return ServiceProvider::SOURCE_ID;
    }

    public function label(): string
    {
        return __('topdesk::topdesk.integration.label');
    }

    public function instructions(): string
    {
        return __('topdesk::topdesk.integration.instructions');
    }

    public function isCompanyManaged(): bool
    {
        return true;
    }

    public function isAvailable(): bool
    {
        return Integration::query()->where('type', ServiceProvider::INTEGRATION_TYPE)->exists();
    }

    public function isActiveFor(User $user): bool
    {
        return Integration::query()->where('type', ServiceProvider::INTEGRATION_TYPE)->get()->contains(
            fn (Integration $integration): bool => filled($integration->config['base_url'] ?? null)
                && filled($integration->config['username'] ?? null)
                && filled($integration->config['api_token'] ?? null),
        );
    }

    public function connectUrl(User $user): ?string
    {
        return null;
    }

    public function connectLabel(): ?string
    {
        return null;
    }
}
