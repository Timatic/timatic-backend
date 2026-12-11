<?php

namespace Database\Factories;

use App\Models\Integration;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'integration_id' => Integration::factory(),
            'number' => 'TIC-'.$this->faker->unique()->numberBetween(1, 99999),
            'external_id' => (string) $this->faker->unique()->numberBetween(10000, 99999),
            'type' => 'issue',
            'title' => $this->faker->sentence(4),
            'url' => $this->faker->url(),
            'opened_at' => now()->subDays(3),
            'closed_at' => null,
            'cached_at' => now(),
        ];
    }
}
