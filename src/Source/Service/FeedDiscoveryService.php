<?php

declare(strict_types=1);

namespace App\Source\Service;

use App\Source\ValueObject\DiscoveredFeed;
use Dom\HTMLDocument;
use Laminas\Feed\Reader\Reader;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Finds the feeds of a web page, so a source can be added by the address of the site:
 * 1. <link rel="alternate" type="application/rss+xml|application/atom+xml"> in the page (taken as they are);
 * 2. only when there is none, common feed addresses of the site, asked in parallel and kept when they parse.
 */
final readonly class FeedDiscoveryService implements FeedDiscoveryServiceInterface
{
    private const array FEED_TYPES = ['application/rss+xml', 'application/atom+xml'];

    private const array COMMON_PATHS = ['/feed', '/rss', '/feed.xml', '/rss.xml', '/atom.xml', '/index.xml'];

    private const int MAX_FEEDS = 10;

    private const int TIMEOUT_SECONDS = 8;

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    public function discover(string $pageUrl): array
    {
        $html = $this->content($this->request($pageUrl, 'text/html, application/xhtml+xml'));
        if ($html === null) {
            return [];
        }

        $linked = $this->linkedFeeds($html, $pageUrl);
        if ($linked !== []) {
            return $linked;
        }

        return $this->feedsAtCommonPaths($pageUrl);
    }

    /**
     * @return list<DiscoveredFeed>
     */
    private function linkedFeeds(string $html, string $pageUrl): array
    {
        $document = HTMLDocument::createFromString($html, \LIBXML_NOERROR);
        $base = $document->querySelector('base[href]')?->getAttribute('href');
        $baseUrl = $base !== null && $base !== '' ? $this->resolve($base, $pageUrl) : $pageUrl;

        $feeds = [];
        foreach ($document->querySelectorAll('link[rel~="alternate" i][href]') as $link) {
            $type = strtolower(trim((string) $link->getAttribute('type')));
            $href = trim((string) $link->getAttribute('href'));
            if ($href === '' || ! \in_array($type, self::FEED_TYPES, true)) {
                continue;
            }
            $url = $this->resolve($href, $baseUrl);
            $title = trim((string) $link->getAttribute('title'));
            $feeds[$url] ??= new DiscoveredFeed($url, $title !== '' ? $title : null);
        }

        return \array_slice(array_values($feeds), 0, self::MAX_FEEDS);
    }

    /**
     * @return list<DiscoveredFeed>
     */
    private function feedsAtCommonPaths(string $pageUrl): array
    {
        // All requests first: the client runs them at the same time
        $responses = [];
        foreach (self::COMMON_PATHS as $path) {
            $url = $this->resolve($path, $pageUrl);
            $responses[$url] = $this->request($url, 'application/rss+xml, application/atom+xml, application/xml, text/xml');
        }

        $feeds = [];
        foreach ($responses as $url => $response) {
            $feed = $this->feedAt($url, $response);
            // A redirect (/feed → /feed/) leads to the same feed: keep the address it ends at once
            if ($feed instanceof DiscoveredFeed) {
                $feeds[$feed->url] ??= $feed;
            }
        }

        return array_values($feeds);
    }

    private function feedAt(string $url, ?ResponseInterface $response): ?DiscoveredFeed
    {
        $title = $this->feedTitle($this->content($response));
        if ($title === null) {
            return null;
        }
        $finalUrl = $response?->getInfo('url');

        return new DiscoveredFeed(\is_string($finalUrl) && $finalUrl !== '' ? $finalUrl : $url, $title !== '' ? $title : null);
    }

    /**
     * The title of a feed ('' when it has none), null when the content is no RSS or Atom.
     */
    private function feedTitle(?string $content): ?string
    {
        if ($content === null) {
            return null;
        }
        try {
            return trim((string) Reader::importString($content)->getTitle());
        } catch (\Throwable) {
            return null;
        }
    }

    private function request(string $url, string $accept): ?ResponseInterface
    {
        try {
            return $this->httpClient->request('GET', $url, [
                'timeout' => self::TIMEOUT_SECONDS,
                'headers' => [
                    'Accept' => $accept,
                    'User-Agent' => 'NewsAggregator/1.0',
                ],
            ]);
        } catch (\Throwable) {
            return null;
        }
    }

    private function content(?ResponseInterface $response): ?string
    {
        if (! $response instanceof ResponseInterface) {
            return null;
        }
        try {
            $status = $response->getStatusCode();

            return $status >= 200 && $status < 300 ? $response->getContent() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * An address of the page made absolute (RFC 3986 reference resolution, without dot segments).
     */
    private function resolve(string $reference, string $base): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $reference) === 1) {
            return $reference;
        }

        $parts = parse_url($base);
        $scheme = ($parts['scheme'] ?? 'https');
        $authority = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');

        if (str_starts_with($reference, '//')) {
            return $scheme . ':' . $reference;
        }
        if (str_starts_with($reference, '/')) {
            return $scheme . '://' . $authority . $reference;
        }

        $path = $parts['path'] ?? '/';
        $directory = substr($path, 0, (int) strrpos($path, '/') + 1);

        return $scheme . '://' . $authority . ($directory !== '' ? $directory : '/') . $reference;
    }
}
