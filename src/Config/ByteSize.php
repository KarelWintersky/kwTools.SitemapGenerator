<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Exception\ConfigException;

final class ByteSize
{
    public const DEFAULT_VALUE = '50m';

    /**
     * Парсит размер в байтах: целое число или число с суффиксом b/k/m/g (1024-кратные).
     */
    public static function parse(mixed $value, string $option): int
    {
        if (is_int($value)) {
            if ($value < 0) {
                throw new ConfigException("Option '{$option}' must be >= 0 bytes, got {$value}");
            }
            return $value;
        }

        if (!is_string($value)) {
            throw new ConfigException(
                "Option '{$option}' must be a byte size (integer or e.g. 50m, 512k, 1g)"
            );
        }

        $value = trim($value);
        if ($value === '') {
            throw new ConfigException("Option '{$option}' must be a non-empty byte size");
        }

        if (preg_match('/^\d+$/', $value)) {
            return (int)$value;
        }

        if (preg_match('/^(\d+)\s*(b|k|kb|m|mb|g|gb)$/i', $value, $m)) {
            $multiplier = match (strtolower($m[2])) {
                'b' => 1,
                'k', 'kb' => 1024,
                'm', 'mb' => 1024 * 1024,
                'g', 'gb' => 1024 * 1024 * 1024,
                default => throw new ConfigException("Option '{$option}' has an unknown size suffix: '{$value}'"),
            };

            $number = (int)$m[1];
            if ($number > intdiv(PHP_INT_MAX, $multiplier)) {
                throw new ConfigException("Option '{$option}' is too large: '{$value}'");
            }

            return $number * $multiplier;
        }

        throw new ConfigException(
            "Option '{$option}' must be a byte size (integer or e.g. 50m, 512k, 1g), got '{$value}'"
        );
    }
}
