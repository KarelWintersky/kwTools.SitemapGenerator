<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\State;

final class State
{
    /**
     * @param array<string, SectionState> $sections
     * @param array<string, string>|null  $database
     */
    public function __construct(
        public readonly array $sections = [],
        public readonly ?array $database = null,
    ) {
    }
}
