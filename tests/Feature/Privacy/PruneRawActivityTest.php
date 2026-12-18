<?php

use App\Models\Activity;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Models\SuggestionBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('deletes events that are older than the retention period', function () {
    $recent = Event::factory()->create(['created_at' => now()->subDays(29)]);
    $expired = Event::factory()->create(['created_at' => now()->subDays(31)]);

    $this->artisan('model:prune', ['--model' => [Event::class]])->assertSuccessful();

    expect(Event::whereKey($recent->id)->exists())->toBeTrue()
        ->and(Event::whereKey($expired->id)->exists())->toBeFalse();
});

it('deletes activities that are older than the retention period', function () {
    $recent = Activity::factory()->create(['created_at' => now()->subDays(29)]);
    $expired = Activity::factory()->create(['created_at' => now()->subDays(31)]);

    $this->artisan('model:prune', ['--model' => [Activity::class]])->assertSuccessful();

    expect(Activity::whereKey($recent->id)->exists())->toBeTrue()
        ->and(Activity::whereKey($expired->id)->exists())->toBeFalse();
});

it('deletes suggestion blocks that are older than the retention period', function () {
    $recent = SuggestionBlock::factory()->create(['created_at' => now()->subDays(29)]);
    $expired = SuggestionBlock::factory()->create(['created_at' => now()->subDays(31)]);

    $this->artisan('model:prune', ['--model' => [SuggestionBlock::class]])->assertSuccessful();

    expect(SuggestionBlock::whereKey($recent->id)->exists())->toBeTrue()
        ->and(SuggestionBlock::whereKey($expired->id)->exists())->toBeFalse();
});

it('deletes suggestions older than the retention period unless they were booked', function () {
    Queue::fake();

    $recent = EntrySuggestion::factory()->create(['created_at' => now()->subDays(29)]);
    $expired = EntrySuggestion::factory()->create(['created_at' => now()->subDays(31)]);
    $dismissed = EntrySuggestion::factory()->trashed()->create(['created_at' => now()->subDays(31)]);
    $booked = EntrySuggestion::factory()->create(['created_at' => now()->subDays(31)]);
    Entry::factory()->create(['entry_suggestion_id' => $booked->id]);

    $this->artisan('model:prune', ['--model' => [EntrySuggestion::class]])->assertSuccessful();

    expect(EntrySuggestion::withTrashed()->orderBy('id')->pluck('id')->all())->toBe([$recent->id, $booked->id]);
});
