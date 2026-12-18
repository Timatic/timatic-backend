<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

class ActivitiesRebuilt
{
    use Dispatchable;

    public function __construct(
        public readonly int $userId,
        public readonly string $date,
    ) {}
}
