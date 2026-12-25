<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\Duration;
use Arris\SitemapGenerator\Exception\ConfigException;
use PHPUnit\Framework\Attributes\DataProvider;

final class DurationTest extends TestCase
{
    #[DataProvider('validProvider')]
    public function testParseValid(int|string $input, int $expected): void
    {
        self::assertSame($expected, Duration::parse($input, 'test'));
    }

    public static function validProvider(): array
    {
        return [
            [0, 0],
            [90, 90],
            ['0', 0],
            ['90', 90],
            ['30s', 30],
            ['10m', 600],
            ['24h', 86400],
            ['7d', 604800],
            ['1w', 604800],
            ['1h30m', 5400],
            ['2d12h30m15s', 172800 + 43200 + 1800 + 15],
        ];
    }

    #[DataProvider('invalidProvider')]
    public function testParseInvalid(mixed $input): void
    {
        $this->expectException(ConfigException::class);
        Duration::parse($input, 'test');
    }

    public static function invalidProvider(): array
    {
        return [[-1], ['-10m'], [''], ['24x'], ['1.5h'], ['m'], [null], [true]];
    }

    public function testFormat(): void
    {
        self::assertSame('0', Duration::format(0));
        self::assertSame('1d2h3m4s', Duration::format(86400 + 7200 + 180 + 4));
    }
}
