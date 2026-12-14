<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\DataTransferObjects;

use Carbon\CarbonImmutable;

readonly class AzureDevOpsWorkItem
{
    public const array FIELDS = ['System.Id', 'System.Title', 'System.WorkItemType', 'System.TeamProject', 'System.CreatedDate', 'Microsoft.VSTS.Common.ClosedDate'];

    public function __construct(
        public int $id,
        public string $title,
        public string $type,
        public string $projectName,
        public CarbonImmutable $createdAt,
        public ?CarbonImmutable $closedAt,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromApi(array $data): self
    {
        $fields = $data['fields'] ?? [];
        $closedAt = $fields['Microsoft.VSTS.Common.ClosedDate'] ?? null;

        return new self(
            id: (int) ($data['id'] ?? $fields['System.Id'] ?? 0),
            title: (string) ($fields['System.Title'] ?? ''),
            type: (string) ($fields['System.WorkItemType'] ?? ''),
            projectName: (string) ($fields['System.TeamProject'] ?? ''),
            createdAt: CarbonImmutable::parse($fields['System.CreatedDate'] ?? null),
            closedAt: is_string($closedAt) ? CarbonImmutable::parse($closedAt) : null,
        );
    }
}
