<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\EmploymentHoursFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property Carbon $effective_from
 * @property list<int> $minutes_per_weekday
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property User $user
 */
class EmploymentHours extends Model
{
    /** @use HasFactory<EmploymentHoursFactory> */
    use HasFactory;

    protected $table = 'employment_hours';

    protected $fillable = [
        'user_id',
        'effective_from',
        'minutes_per_weekday',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
            'minutes_per_weekday' => 'array',
        ];
    }
}
