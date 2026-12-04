<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CustomerEmailDomainFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A domain the email addresses of a customer end in, stored lowercase without a leading "@" or trailing dot.
 *
 * @property int $customer_id
 * @property string $domain
 * @property ?Customer $customer
 */
class CustomerEmailDomain extends Model
{
    /** @use HasFactory<CustomerEmailDomainFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'domain',
    ];

    public static function normalise(string $domain): string
    {
        return rtrim(ltrim(Str::lower(trim($domain)), '@'), '.');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
