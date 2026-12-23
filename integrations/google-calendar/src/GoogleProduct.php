<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar;

use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;

enum GoogleProduct: string
{
    case Calendar = 'google_calendar';
    case Meet = 'google_meet';

    public function scope(): string
    {
        return match ($this) {
            self::Calendar => 'https://www.googleapis.com/auth/calendar.events.readonly',
            self::Meet => 'openid https://www.googleapis.com/auth/meetings.space.readonly',
        };
    }

    /** @return class-string<GoogleCalendarConnection>|class-string<GoogleMeetConnection> */
    public function connectionClass(): string
    {
        return match ($this) {
            self::Calendar => GoogleCalendarConnection::class,
            self::Meet => GoogleMeetConnection::class,
        };
    }

    public function stateCacheKey(string $nonce): string
    {
        return "{$this->value}.state.{$nonce}";
    }
}
