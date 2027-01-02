<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\EmploymentHours;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmploymentHours>
 */
class EmploymentHoursFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'effective_from' => '2020-01-01',
            'minutes_per_weekday' => [480, 480, 480, 480, 480, 0, 0],
        ];
    }
}
