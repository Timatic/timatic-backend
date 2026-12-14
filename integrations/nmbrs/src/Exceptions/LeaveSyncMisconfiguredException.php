<?php

declare(strict_types=1);

namespace Timatic\Nmbrs\Exceptions;

use RuntimeException;

class LeaveSyncMisconfiguredException extends RuntimeException
{
    public static function missingLeaveBudget(): self
    {
        return new self('The NMBRS leave sync needs a budget of type leave, but none exists.');
    }

    public static function missingCompanyId(): self
    {
        return new self('The NMBRS integration has no company_id configured. Reconnect it.');
    }
}
