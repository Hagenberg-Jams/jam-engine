<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine;

/**
 * Formats the size of a download for the page, in decimal units as file hosts and stores show them.
 */
class FileSize
{
    public static function format(int $bytes): string
    {
        if ($bytes < 1_000_000) {
            return max(1, (int) round($bytes / 1000)) . ' kB';
        }

        if ($bytes < 1_000_000_000) {
            return self::number($bytes / 1_000_000) . ' MB';
        }

        return self::number($bytes / 1_000_000_000) . ' GB';
    }

    /**
     * One decimal below ten, so that 1.4 GB does not become 1 GB. Whole numbers above.
     */
    private static function number(float $value): string
    {
        if ($value < 9.95) {
            return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
        }

        return (string) (int) round($value);
    }
}
