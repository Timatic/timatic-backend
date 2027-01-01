<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;

/**
 * @extends Factory<GoogleMeetConnection>
 */
class GoogleMeetConnectionFactory extends Factory
{
    protected $model = GoogleMeetConnection::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'google_user_id' => '100000000000000000001',
            'access_token' => 'an-access-token',
            'refresh_token' => 'a-refresh-token',
            'expires_at' => now()->addHour(),
        ];
    }
}
