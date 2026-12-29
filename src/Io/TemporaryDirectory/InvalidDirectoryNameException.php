<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Io\TemporaryDirectory;

final class InvalidDirectoryNameException extends \Exception
{
    public static function create(string $directoryName): self
    {
        return new self("The directory name `{$directoryName}` contains invalid characters.");
    }
}
