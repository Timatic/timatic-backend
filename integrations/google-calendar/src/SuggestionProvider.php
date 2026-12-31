<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar;

use App\Integrations\Suggestions\SuggestionProviderInterface;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Facades\URL;

class SuggestionProvider implements SuggestionProviderInterface
{
    protected GoogleProduct $product = GoogleProduct::Calendar;

    public function sourceId(): string
    {
        return $this->product->value;
    }

    public function label(): string
    {
        return __("google_calendar::{$this->product->value}.integration.label");
    }

    public function instructions(): string
    {
        return __("google_calendar::{$this->product->value}.integration.instructions");
    }

    public function isCompanyManaged(): bool
    {
        return false;
    }

    public function isAvailable(): bool
    {
        return Integration::query()->where('type', $this->product->value)->exists();
    }

    public function isActiveFor(User $user): bool
    {
        return $this->product->connectionClass()::query()->where('user_id', $user->id)->exists();
    }

    /** The link is handed out with the list, so it lasts long enough for a user to read the instructions first. */
    public function connectUrl(User $user): string
    {
        return URL::temporarySignedRoute("{$this->product->value}.connect", now()->addHour(), ['user' => $user->id]);
    }

    public function connectLabel(): string
    {
        return __('integrations.connect');
    }
}
