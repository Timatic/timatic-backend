<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\DataTransferObjects;

readonly class MeetSpace
{
    public function __construct(public string $meetingCode) {}
}
