<?php

namespace Database\Factories;

use App\Models\EntrySuggestion;
use App\Models\Source;
use App\Models\SuggestionBlock;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SuggestionBlock>
 */
class SuggestionBlockFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entry_suggestion_id' => EntrySuggestion::factory(),
            'started_at' => Carbon::now()->subWeek()->setTime(0, 0, 0),
            'ended_at' => Carbon::now()->subWeek()->setTime(0, 10, 0),
            'user_id' => User::factory(),
            'source_id' => Source::factory(),
        ];
    }
}
