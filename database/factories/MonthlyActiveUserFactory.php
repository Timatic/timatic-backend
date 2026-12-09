<?php

namespace Database\Factories;

use App\Models\MonthlyActiveUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthlyActiveUser>
 */
class MonthlyActiveUserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstActivityAt = $this->faker->dateTimeBetween('-1 year', '-1 month');

        return [
            'period' => $firstActivityAt->format('Y-m'),
            'user_id' => User::factory(),
            'first_activity_at' => $firstActivityAt,
        ];
    }
}
