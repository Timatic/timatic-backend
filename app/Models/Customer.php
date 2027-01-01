<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property ?int $id
 * @property ?string $external_id
 * @property ?string $name
 * @property ?string $color
 * @property ?string $hourly_rate
 * @property ?string $share_token_hash
 * @property bool $is_own_organization
 * @property ?int $account_manager_user_id
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property ?Carbon $deleted_at
 * @property ?User $accountManager
 * @property Collection<int, TrackedDomain> $trackedDomains
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'external_id',
        'name',
        'color',
        'hourly_rate',
        'is_own_organization',
        'account_manager_user_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'share_token_hash',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function accountManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_manager_user_id');
    }

    /**
     * @return HasMany<TrackedDomain, $this>
     */
    public function trackedDomains(): HasMany
    {
        return $this->hasMany(TrackedDomain::class);
    }

    protected function casts(): array
    {
        return [
            'is_own_organization' => 'boolean',
        ];
    }
}
