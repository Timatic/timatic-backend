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
 * @property string $project_id
 * @property string $project_name
 * @property ?int $customer_id
 * @property ?int $budget_id
 */
class ProjectMapping extends Model
{
    protected $table = 'azure_devops_project_mappings';

    protected $fillable = [
        'integration_id',
        'project_id',
        'project_name',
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
