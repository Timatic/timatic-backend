<?php

declare(strict_types=1);

namespace App\Integrations\Git;

final class CommitAttribution
{
    public static function hasAgent(string $commitMessage): bool
    {
        return preg_match('/^[ \t]*(?:Claude|Co-authored-by:.*<noreply@anthropic\.com>)[ \t\r]*$/mi', $commitMessage) === 1;
    }
}
