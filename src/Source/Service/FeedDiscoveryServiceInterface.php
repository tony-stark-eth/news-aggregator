<?php

declare(strict_types=1);

namespace App\Source\Service;

use App\Source\ValueObject\DiscoveredFeed;

interface FeedDiscoveryServiceInterface
{
    /**
     * The RSS and Atom feeds of a web page: those it links to, else those at common addresses of its site.
     *
     * @return list<DiscoveredFeed> empty when none was found or the page could not be read
     */
    public function discover(string $pageUrl): array;
}
