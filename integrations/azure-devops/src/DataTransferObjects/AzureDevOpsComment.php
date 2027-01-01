<?php

declare(strict_types=1);

namespace Timatic\AzureDevOps\DataTransferObjects;

use Carbon\CarbonImmutable;

readonly class AzureDevOpsComment
{
    public function __construct(
        public int $id,
        public string $text,
        public string $authorName,
        public ?string $authorEmail,
        public CarbonImmutable $createdAt,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromApi(array $data): self
    {
        $email = $data['createdBy']['uniqueName'] ?? null;

        return new self(
            id: (int) ($data['id'] ?? $data['commentId'] ?? 0),
            text: trim(strip_tags((string) ($data['text'] ?? ''))),
            authorName: (string) ($data['createdBy']['displayName'] ?? ''),
            authorEmail: is_string($email) && str_contains($email, '@') ? $email : null,
            createdAt: CarbonImmutable::parse($data['createdDate'] ?? null),
        );
    }
}
