<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Timatic\GoogleCalendar\Database\Factories\GoogleMeetConnectionFactory;
use Timatic\GoogleCalendar\GoogleConnection;

/**
 * @property ?string $google_user_id
 */
class GoogleMeetConnection extends GoogleConnection
{
    /** @use HasFactory<GoogleMeetConnectionFactory> */
    use HasFactory;

    protected static function newFactory(): GoogleMeetConnectionFactory
    {
        return new GoogleMeetConnectionFactory;
    }
}
