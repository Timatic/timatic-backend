<?php

declare(strict_types=1);

namespace App\Enums;

enum CommitEventType: string
{
    case Created = 'commit_created';
    case CreatedByAgent = 'commit_created_by_agent';

    public static function ofMessage(string $commitMessage): self
    {
        return preg_match('/^[ \t]*(?:Claude|Co-authored-by:.*<noreply@anthropic\.com>)[ \t\r]*$/mi', $commitMessage) === 1
            ? self::CreatedByAgent
            : self::Created;
    }
}
