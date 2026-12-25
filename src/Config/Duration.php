<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Exception\ConfigException;

final class Duration
{
    /**
     * Парсит длительность: целое число секунд или строка вида `10m`, `24h`, `7d`, `1w`,
     * а также комбинации `1h30m`. Неотрицательное значение; 0 разрешено.
     */
    public static function parse(mixed $value, string $option): int
    {
        if (is_int($value)) {
            if ($value < 0) {
                throw new ConfigException("Option '{$option}' must be >= 0 seconds, got {$value}");
            }
            return $value;
        }

        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                throw new ConfigException("Option '{$option}' must be a non-empty duration");
            }

            if (preg_match('/^\d+$/', $value)) {
                return (int)$value;
            }

            if (preg_match('/^(?:(\d+)w)?(?:(\d+)d)?(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?$/', $value, $m)
                && preg_match('/\d/', $value)
            ) {
                $weeks = (int)($m[1] ?? 0);
                $days = (int)($m[2] ?? 0);
                $hours = (int)($m[3] ?? 0);
                $minutes = (int)($m[4] ?? 0);
                $seconds = (int)($m[5] ?? 0);

                return $weeks * 604800 + $days * 86400 + $hours * 3600 + $minutes * 60 + $seconds;
            }
        }

        $display = is_scalar($value) ? (string)$value : gettype($value);
        throw new ConfigException(
            "Option '{$option}' must be a non-negative duration (seconds or e.g. 10m, 24h, 7d, 1w), got '{$display}'"
        );
    }

    public static function format(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0';
        }

        $parts = [];
        foreach (['w' => 604800, 'd' => 86400, 'h' => 3600, 'm' => 60, 's' => 1] as $unit => $size) {
            if ($seconds >= $size) {
                $parts[] = intdiv($seconds, $size) . $unit;
                $seconds %= $size;
            }
        }

        return implode('', $parts);
    }
}
