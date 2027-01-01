<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\Models;

use App\Models\Budget;
use App\Models\Customer;
use App\Models\Integration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $integration_id
 * @property string $repository_id
 * @property string $project_name
 * @property string $repository_name
 * @property ?int $customer_id
 * @property ?int $budget_id
 */
class RepositoryMapping extends Model
{
    protected $table = 'azure_devops_repository_mappings';

    protected $fillable = [
        'integration_id',
        'repository_id',
        'project_name',
        'repository_name',
        'customer_id',
        'budget_id',
    ];

    /** @return BelongsTo<Integration, $this> */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }
}
