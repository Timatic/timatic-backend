<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\DataTransferObjects;

readonly class ConferenceRecord
{
    public function __construct(
        public string $name,
        public string $spaceName,
    ) {}
}
