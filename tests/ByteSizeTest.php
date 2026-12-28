<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ByteSize;
use Arris\SitemapGenerator\Exception\ConfigException;
use PHPUnit\Framework\Attributes\DataProvider;

final class ByteSizeTest extends TestCase
{
    #[DataProvider('validProvider')]
    public function testParseValid(int|string $input, int $expected): void
    {
        self::assertSame($expected, ByteSize::parse($input, 'test'));
    }

    public static function validProvider(): array
    {
        return [
            [0, 0],
            [12345, 12345],
            ['12345', 12345],
            ['512b', 512],
            ['10k', 10240],
            ['10K', 10240],
            ['10kb', 10240],
            ['50m', 52428800],
            ['50M', 52428800],
            ['50mb', 52428800],
            ['1g', 1073741824],
            ['2Gb', 2 * 1024 * 1024 * 1024],
            ['50 m', 52428800],
        ];
    }

    #[DataProvider('invalidProvider')]
    public function testParseInvalid(mixed $input): void
    {
        $this->expectException(ConfigException::class);
        ByteSize::parse($input, 'test');
    }

    public static function invalidProvider(): array
    {
        return [[-1], [''], ['abc'], ['10x'], ['1.5m'], [null], [true]];
    }
}
