<?php

namespace App\Models;

use App\Events\CreatingActivity;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Database\Factories\ActivityFactory;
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
 * @property ?string $source_id
 * @property ?string $user_id
 * @property ?int $budget_id
 * @property ?string $ticket_id
 * @property ?string $ticket_number
 * @property ?string $ticket_type
 * @property ?string $title
 * @property ?string $description
 * @property ?int $customer_id
 * @property Carbon $started_at
 * @property Carbon $ended_at
 * @property ?bool $is_internal
 * @property ?int $entry_suggestion_id
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property Collection<int, Event> $events
 * @property ?EntrySuggestion $entrySuggestion
 */
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    use MassPrunable;

    public const RETENTION_DAYS = 30;

    public const SLOT_MINUTES = 5;

    protected $fillable = [
        'started_at',
        'ended_at',
        'customer_id',
        'ticket_id',
        'user_id',
        'description',
    ];

    /**
     * @var array<string, class-string>
     */
    protected $dispatchesEvents = [
        'creating' => CreatingActivity::class,
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'id' => 'integer',
            'customer_id' => 'integer',
            'is_internal' => 'bool',
        ];
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return $this->newQuery()->where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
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

    /**
     * @param  Collection<int, Entry>  $entries
     * @param  Collection<int, Activity>  $activities
     * @return Collection<int, Activity>
     */
    public function subtractOverlapWith(Collection $entries, Collection $activities): Collection
    {
        $overlapping = new PeriodCollection(
            ...$entries->map(fn (Entry $entry) => self::period($entry->started_at, $entry->ended_at))->all(),
            ...$activities->map(fn (Activity $other) => self::period($other->started_at, $other->ended_at))->all(),
        );

        $segments = PeriodCollection::make(self::period($this->started_at, $this->ended_at))->subtract($overlapping);

        /** @var Collection<int, Activity> $parts */
        $parts = new Collection;

        if ($segments->count() === 1) {
            $this->started_at = Carbon::instance($segments[0]->start());
            $this->ended_at = Carbon::instance($segments[0]->end());

            return $parts->push($this);
        }

        foreach ($segments as $segment) {
            $part = $this->replicate(except: ['started_at', 'ended_at']);
            $part->started_at = Carbon::instance($segment->start());
            $part->ended_at = Carbon::instance($segment->end());
            $part->setRelation('events', $this->events->filter(
                fn (Event $event) => $event->effectiveStart()->lt($segment->end()) && $event->ended_at->gt($segment->start())
            ));
            $parts->push($part);
        }

        return $parts;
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

    private static function period(CarbonInterface $start, CarbonInterface $end): Period
    {
        return new Period(
            DateTimeImmutable::createFromInterface($start),
            DateTimeImmutable::createFromInterface($end),
            Precision::SECOND(),
            Boundaries::EXCLUDE_END(),
        );
    }
}
