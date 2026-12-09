<?php

namespace App\DataTransferObjects;

readonly class ActiveUserTotal
{
    public function __construct(
        public string $period,
        public int $activeUsers,
        public bool $isClosed,
    ) {}
}
