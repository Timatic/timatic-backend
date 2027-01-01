<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\DataTransferObjects;

readonly class Participant
{
    public function __construct(
        public string $name,
        public ?string $googleUserId,
        public ?string $displayName,
    ) {}
}
