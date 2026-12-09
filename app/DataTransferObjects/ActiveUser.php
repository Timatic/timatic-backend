<?php

namespace App\DataTransferObjects;

use Carbon\CarbonImmutable;

readonly class ActiveUser
{
    public function __construct(
        public string $period,
        public int $userId,
        public CarbonImmutable $firstActivityAt,
        public bool $isClosed,
    ) {}
}
