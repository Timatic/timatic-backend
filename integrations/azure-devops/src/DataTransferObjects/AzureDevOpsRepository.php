<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\DataTransferObjects;

readonly class AzureDevOpsRepository
{
    public function __construct(
        public string $id,
        public string $name,
        public string $projectName,
        public bool $isDisabled,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromApi(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            name: (string) ($data['name'] ?? ''),
            projectName: (string) ($data['project']['name'] ?? ''),
            isDisabled: (bool) ($data['isDisabled'] ?? false),
        );
    }
}
