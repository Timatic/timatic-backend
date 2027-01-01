<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Timatic\GoogleCalendar\Database\Factories\GoogleCalendarConnectionFactory;
use Timatic\GoogleCalendar\GoogleConnection;

/**
 * A user's grant to read their Google Calendar. It lives here rather than on the user because it is
 * this integration's to hold: a user without one is not half connected, they simply never asked for
 * their calendar to be read.
 */
class GoogleCalendarConnection extends GoogleConnection
{
    /** @use HasFactory<GoogleCalendarConnectionFactory> */
    use HasFactory;

    protected static function newFactory(): GoogleCalendarConnectionFactory
    {
        return new GoogleCalendarConnectionFactory;
    }
}
