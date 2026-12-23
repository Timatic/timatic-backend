<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\DataTransferObjects;

use Carbon\CarbonImmutable;

readonly class ParticipantSession
{
    public function __construct(
        public CarbonImmutable $startedAt,
        public CarbonImmutable $endedAt,
    ) {}
}
