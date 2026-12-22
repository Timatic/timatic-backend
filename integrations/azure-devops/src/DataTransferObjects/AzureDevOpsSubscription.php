<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\DataTransferObjects;

readonly class AzureDevOpsSubscription
{
    public function __construct(
        public string $id,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromApi(array $data): self
    {
        return new self(id: (string) ($data['id'] ?? ''));
    }
}
