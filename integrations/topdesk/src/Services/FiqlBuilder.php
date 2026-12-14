<?php

namespace Timatic\Topdesk\Services;

final class FiqlBuilder
{
    private const RECENT_WEEKS = 3;

    public static function build(
        ?string $branchId,
        ?string $search,
        string $branchField,
        string $keyPattern,
    ): ?string {
        $parts = [];

        if ($branchId !== null) {
            $parts[] = $branchField.'=='.self::quote($branchId);
        } elseif ($search === null || $search === '') {
            return null;
        }

        if ($search !== null && $search !== '') {
            $parts[] = preg_match('/^'.$keyPattern.'$/i', $search)
                ? 'number=='.self::quote($search)
                : 'briefDescription=contains='.self::quote($search);
        } else {
            $since = now()->subWeeks(self::RECENT_WEEKS)->toIso8601String();
            $parts[] = "modificationDate=gt='{$since}'";
        }

        return implode(';', $parts);
    }

    // Spaces and reserved characters such as , (OR) and ; (AND) are only literal inside quotes
    public static function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }
}
