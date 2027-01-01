<?php

namespace App\Models;

use App\DataTransferObjects\DerivedPermission;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasPermissions;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property ?int $team_id
 * @property ?string $external_id
 * @property string $email
 * @property ?string $given_name
 * @property ?string $family_name
 * @property ?string $full_name
 * @property ?string $bitbucket_account_id
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property ?Carbon $deleted_at
 * @property ?Team $team
 * @property Collection<int, Permission> $permissions
 * @property Collection<int, EmploymentHours> $employmentHours
 */
class User extends \Illuminate\Foundation\Auth\User implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasPermissions;
    use HasRoles;
    use SoftDeletes;

    protected ?int $isImpersonatedById = null;

    protected $fillable = [
        'external_id',
        'email',
        'given_name',
        'family_name',
        'team_id',
        'bitbucket_account_id',
    ];

    /** @var array<int, DerivedPermission> */
    public array $derivedPermissions = [];

    /** @return SupportCollection<int, string> */
    protected function getGuardNames(): SupportCollection
    {
        return new SupportCollection(['web']);
    }

    public function getFilamentName(): string
    {
        return $this->given_name.' '.$this->family_name;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasPermissionTo('admin_panel.access');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return HasMany<EmploymentHours, $this>
     */
    public function employmentHours(): HasMany
    {
        return $this->hasMany(EmploymentHours::class)->orderByDesc('effective_from');
    }

    public function getEmploymentMinutesOn(CarbonInterface $date): int
    {
        $employmentHours = $this->employmentHours->first(
            fn (EmploymentHours $employmentHours): bool => $employmentHours->effective_from->toDateString() <= $date->toDateString()
        );

        return $employmentHours->minutes_per_weekday[$date->dayOfWeekIso - 1] ?? 0;
    }

    public function getFullNameAttribute(): string
    {
        return $this->given_name.' '.$this->family_name;
    }

    public function impersonate(): void
    {
        $this->isImpersonatedById = Auth::user()?->getAuthIdentifier();
    }

    public function isImpersonated(): bool
    {
        return $this->isImpersonatedById !== null;
    }

    public function impersonatedById(): ?int
    {
        return $this->isImpersonatedById;
    }
}
