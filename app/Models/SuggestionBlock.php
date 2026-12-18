<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Database\Factories\SuggestionBlockFactory;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Spatie\Period\Boundaries;
use Spatie\Period\Period;
use Spatie\Period\PeriodCollection;
use Spatie\Period\Precision;

/**
 * @property int $id
 * @property ?int $entry_suggestion_id
 * @property ?string $source_id
 * @property ?string $user_id
 * @property ?int $budget_id
 * @property ?string $ticket_id
 * @property ?string $ticket_number
 * @property ?string $ticket_type
 * @property ?string $title
 * @property ?string $description
 * @property ?string $customer_id
 * @property Carbon $started_at
 * @property Carbon $ended_at
 * @property ?bool $is_internal
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property Collection<int, Event> $events
 * @property ?EntrySuggestion $entrySuggestion
 */
class SuggestionBlock extends Model
{
    /** @use HasFactory<SuggestionBlockFactory> */
    use HasFactory;

    use MassPrunable;

    private const int SLOT_MINUTES = 5;

    protected $fillable = [
        'started_at',
        'ended_at',
        'customer_id',
        'ticket_id',
        'user_id',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'id' => 'integer',
            'is_internal' => 'bool',
        ];
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return $this->newQuery()->where('created_at', '<', now()->subDays(Activity::RETENTION_DAYS));
    }

    /**
     * @param  Collection<int, covariant Entry|Activity|SuggestionBlock>  $claims
     * @return Collection<int, SuggestionBlock>
     */
    public function cutAround(Collection $claims): Collection
    {
        $ownPeriod = $this->periodOfAtLeastASecond();
        $unclaimedPeriods = PeriodCollection::make($ownPeriod)->subtract(new PeriodCollection(
            ...$claims->map(fn (Entry|Activity|SuggestionBlock $claim) => $this->period($claim->started_at, $claim->ended_at))->values()->all(),
        ));

        if ($unclaimedPeriods->count() === 1 && $unclaimedPeriods[0]->equals($ownPeriod)) {
            /** @var Collection<int, SuggestionBlock> */
            return new Collection([$this]);
        }

        return (new Collection($unclaimedPeriods))
            ->map(fn (Period $unclaimed) => $this->partWithin($unclaimed))
            ->filter(fn (?SuggestionBlock $part) => $part !== null && $part->started_at->diffInMinutes($part->ended_at) >= self::SLOT_MINUTES)
            ->values();
    }

    public function roundToSlots(): void
    {
        $start = $this->started_at->roundMinutes(self::SLOT_MINUTES);
        $end = $this->ended_at->roundMinutes(self::SLOT_MINUTES);

        if ($start->diffInMinutes($end) < self::SLOT_MINUTES) {
            $start = $this->started_at->floorMinutes(self::SLOT_MINUTES);
            $end = $this->ended_at->ceilMinutes(self::SLOT_MINUTES)->max($start->copy()->addMinutes(self::SLOT_MINUTES));
        }

        $this->started_at = $start;
        $this->ended_at = $end;
    }

    /**
     * @return BelongsToMany<Event, $this>
     */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class);
    }

    /**
     * @return BelongsTo<EntrySuggestion, $this>
     */
    public function entrySuggestion(): BelongsTo
    {
        return $this->belongsTo(EntrySuggestion::class);
    }

    private function partWithin(Period $unclaimed): ?SuggestionBlock
    {
        $events = $this->events
            ->filter(fn (Event $event) => $event->effectiveStart()->lt($unclaimed->end()) && $event->ended_at->gt($unclaimed->start()))
            ->values();

        if ($events->isEmpty()) {
            return null;
        }

        $part = $this->replicate(except: ['started_at', 'ended_at']);
        $part->started_at = Carbon::instance($unclaimed->start())->max($events->min(fn (Event $event) => $event->effectiveStart()));
        $part->ended_at = Carbon::instance($unclaimed->end())->min($events->max('ended_at'));
        $part->setRelation('events', $events);

        return $part;
    }

    private function periodOfAtLeastASecond(): Period
    {
        return $this->period($this->started_at, $this->ended_at->max($this->started_at->copy()->addSecond()));
    }

    private function period(CarbonInterface $start, CarbonInterface $end): Period
    {
        return new Period(
            DateTimeImmutable::createFromInterface($start),
            DateTimeImmutable::createFromInterface($end),
            Precision::SECOND(),
            Boundaries::EXCLUDE_END(),
        );
    }
}
