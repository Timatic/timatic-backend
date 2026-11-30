<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Http\Controllers;

use App\Models\ApiToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;
use Timatic\GoogleCalendar\Http\Requests\StoreMeetCallRequest;
use Timatic\GoogleCalendar\Jobs\StoreMeetCallJob;

class StoreMeetCallController
{
    public function __invoke(StoreMeetCallRequest $request, #[CurrentUser] User|ApiToken $user): Response
    {
        // An api token has no calendar and nobody it stands for.
        abort_unless($user instanceof User, 403);

        /** @var array{meetingCode: string, title?: ?string, startedAt: string, endedAt: string} $attributes */
        $attributes = $request->validated('data.attributes');

        StoreMeetCallJob::dispatch(
            $user->id,
            $attributes['meetingCode'],
            $attributes['title'] ?? null,
            CarbonImmutable::parse($attributes['startedAt']),
            CarbonImmutable::parse($attributes['endedAt']),
        );

        return response()->noContent();
    }
}
