<?php

namespace App\Events;

use App\Models\Event;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EventDeleted
{
    use Dispatchable, SerializesModels;

    public function __construct(protected Event $event) {}

    public function getEvent(): Event
    {
        return $this->event;
    }
}
