<?php

declare(strict_types=1);

namespace App\Source\Exception;

/**
 * The address answered, but not with RSS or Atom (usually a web page): FeedDiscoveryServiceInterface may find
 * its feeds.
 */
final class NotAFeedException extends \RuntimeException
{
    public static function fromUrl(string $url, ?\Throwable $previous = null): self
    {
        return new self(sprintf('"%s" is not an RSS or Atom feed', $url), 0, $previous);
    }
}
