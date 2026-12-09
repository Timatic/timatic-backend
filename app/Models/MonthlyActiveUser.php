<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MonthlyActiveUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user who was active in a closed month. Written once when the month closes and never changed,
 * so an entry edited afterwards does not change who was billed for that month.
 *
 * @property int $id
 * @property string $period
 * @property int $user_id
 * @property CarbonImmutable $first_activity_at
 */
class MonthlyActiveUser extends Model
{
    /** @use HasFactory<MonthlyActiveUserFactory> */
    use HasFactory;

    protected $fillable = [
        'period',
        'user_id',
        'first_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'first_activity_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
