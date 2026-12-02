<?php

declare(strict_types=1);

namespace App\Source\ValueObject;

/**
 * A feed that a web page links to or that sits at a common address of its site.
 */
final readonly class DiscoveredFeed
{
    public function __construct(
        public string $url,
        public ?string $title,
    ) {
    }
}
