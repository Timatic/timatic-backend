<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

readonly class CustomerShareLink
{
    public function __construct(
        public int $customerId,
        public string $token,
    ) {}
}
