<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Timatic\GoogleCalendar\DataTransferObjects\AttendedCall;
use Timatic\GoogleCalendar\DataTransferObjects\ParticipantSession;
use Timatic\GoogleCalendar\Services\MeetCallService;

class StoreMeetCallJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        private readonly int $userId,
        private readonly string $meetingCode,
        private readonly ?string $title,
        private readonly CarbonImmutable $startedAt,
        private readonly CarbonImmutable $endedAt,
    ) {}

    public function handle(MeetCallService $meetCallService): void
    {
        $call = $this->attendedCall();
        $calendarEvents = $meetCallService->fetchCalendarEvents($this->userId, $this->startedAt, $this->endedAt);

        $meetCallService->storeCall($this->userId, $call, $meetCallService->findCalendarEvent($call, $calendarEvents), $this->title);
    }

    public function failed(): void
    {
        app(MeetCallService::class)->storeCall($this->userId, $this->attendedCall(), null, $this->title);
    }

    private function attendedCall(): AttendedCall
    {
        return new AttendedCall($this->meetingCode, collect([new ParticipantSession($this->startedAt, $this->endedAt)]));
    }
}
