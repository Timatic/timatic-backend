<?php

declare(strict_types=1);

namespace App\Models;

use App\DataTransferObjects\Ticket as TicketData;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ?int $id
 * @property int $integration_id
 * @property string $number
 * @property string $external_id
 * @property string $type
 * @property string $title
 * @property string $url
 * @property CarbonImmutable $opened_at
 * @property ?CarbonImmutable $closed_at
 * @property CarbonImmutable $cached_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property ?Integration $integration
 */
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory;

    protected $fillable = [
        'integration_id',
        'number',
        'external_id',
        'type',
        'title',
        'url',
        'opened_at',
        'closed_at',
        'cached_at',
    ];

    public function toDataTransferObject(): TicketData
    {
        return new TicketData(
            type: $this->type,
            id: $this->external_id,
            number: $this->number,
            title: $this->title,
            opened_at: $this->opened_at,
            closed_at: $this->closed_at,
            url: $this->url,
        );
    }

    /**
     * @return BelongsTo<Integration, $this>
     */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    protected function casts(): array
    {
        return [
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'cached_at' => 'immutable_datetime',
        ];
    }
}
