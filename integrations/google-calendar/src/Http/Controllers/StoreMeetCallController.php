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
    /**
     * Answers before the event exists: looking the call up in the calendar is slow and may fail, and
     * the extension only needs to know that the call arrived.
     *
     * @param  User|ApiToken  $user
     */
    public function __invoke(StoreMeetCallRequest $request, #[CurrentUser] $user): Response
    {
        // A call is attended by a person; an api token has no calendar and nobody it stands for.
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
