<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\DataTransferObjects;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

readonly class AttendedCall
{
    /** @param Collection<int, ParticipantSession> $sessions */
    public function __construct(
        public string $meetingCode,
        public Collection $sessions,
        public ?string $conferenceRecord = null,
        public ?string $title = null,
    ) {}

    public function startedAt(): CarbonImmutable
    {
        return $this->sessions->min('startedAt');
    }

    public function endedAt(): CarbonImmutable
    {
        return $this->sessions->max('endedAt');
    }
}
