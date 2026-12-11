<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property ?int $id
 * @property string $number
 * @property string $external_id
 * @property string $type
 * @property string $title
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory;

    protected $fillable = [
        'number',
        'external_id',
        'type',
        'title',
    ];
}
