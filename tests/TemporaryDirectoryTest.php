<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Io\TemporaryDirectory\InvalidDirectoryNameException;
use Arris\SitemapGenerator\Io\TemporaryDirectory\TemporaryDirectory;

final class TemporaryDirectoryTest extends TestCase
{
    public function testCreatePathAndDelete(): void
    {
        $dir = $this->createTempDir();

        $temp = new TemporaryDirectory($dir);
        $temp->name('.sitemap-test')->permission(0775)->create();

        self::assertDirectoryExists($temp->path());
        self::assertFileDoesNotExist($temp->path('file.txt'));

        $file = $temp->path('file.txt');
        file_put_contents($file, 'data');
        self::assertSame('data', (string)file_get_contents($file));

        self::assertTrue($temp->delete());
        self::assertDirectoryDoesNotExist($temp->path());
    }

    public function testInvalidNameIsRejected(): void
    {
        $temp = new TemporaryDirectory($this->createTempDir());

        $this->expectException(InvalidDirectoryNameException::class);
        $temp->name('bad/name');
    }
}
