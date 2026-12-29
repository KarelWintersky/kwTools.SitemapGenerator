<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Io;

final class PathAlreadyExistsException extends \Exception
{
    public static function create(string $path): self
    {
        return new self("Path `{$path}` already exists.");
    }
}
