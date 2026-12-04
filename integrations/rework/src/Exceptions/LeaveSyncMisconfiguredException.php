<?php

declare(strict_types=1);

namespace Timatic\Rework\Exceptions;

use RuntimeException;

class LeaveSyncMisconfiguredException extends RuntimeException
{
    public static function missingLeaveBudget(): self
    {
        return new self('The Rework leave sync needs a budget of type leave, but none exists.');
    }
}
