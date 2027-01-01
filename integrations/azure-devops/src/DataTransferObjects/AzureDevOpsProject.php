<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\DataTransferObjects;

readonly class AzureDevOpsProject
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromApi(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            name: (string) ($data['name'] ?? ''),
        );
    }
}
