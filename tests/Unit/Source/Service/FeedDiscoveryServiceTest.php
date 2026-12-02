<?php

declare(strict_types=1);

namespace App\Tests\Unit\Source\Service;

use App\Source\Service\FeedDiscoveryService;
use App\Source\ValueObject\DiscoveredFeed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(FeedDiscoveryService::class)]
final class FeedDiscoveryServiceTest extends TestCase
{
    private const string RSS = '<?xml version="1.0"?><rss version="2.0"><channel><title>Blog posts</title><item><title>A</title><link>https://example.com/a</link></item></channel></rss>';

    public function testFindsTheFeedsAPageLinksTo(): void
    {
        $html = <<<'HTML'
            <!doctype html><html><head>
            <link rel="alternate" type="application/rss+xml" title="All posts" href="/feed.xml">
            <link rel="Alternate" type="Application/Atom+XML" href="comments/atom.xml">
            <link rel="alternate" type="application/rss+xml" title="Again" href="https://example.com/feed.xml">
            <link rel="alternate" hreflang="de" href="/de/">
            <link rel="stylesheet" type="text/css" href="/style.css">
            </head><body></body></html>
            HTML;
        $requested = [];
        $client = new MockHttpClient(static function (string $method, string $url) use ($html, &$requested): MockResponse {
            $requested[] = $url;

            return new MockResponse($html);
        });

        $feeds = new FeedDiscoveryService($client)->discover('https://example.com/blog/post');

        self::assertEquals([
            new DiscoveredFeed('https://example.com/feed.xml', 'All posts'),
            new DiscoveredFeed('https://example.com/blog/comments/atom.xml', null),
        ], $feeds);
        // Linked feeds are enough: no guessing
        self::assertSame(['https://example.com/blog/post'], $requested);
    }

    public function testABaseElementChangesWhereRelativeAddressesPoint(): void
    {
        $html = '<html><head><base href="https://cdn.example.org/site/"><link rel="alternate" type="application/atom+xml" href="atom.xml"></head></html>';
        $client = new MockHttpClient(new MockResponse($html));

        $feeds = new FeedDiscoveryService($client)->discover('https://example.com/');

        self::assertEquals([new DiscoveredFeed('https://cdn.example.org/site/atom.xml', null)], $feeds);
    }

    public function testTriesCommonAddressesWhenThePageLinksToNoFeed(): void
    {
        $client = new MockHttpClient(static fn (string $method, string $url): MockResponse => match ($url) {
            'https://example.com:8080/news' => new MockResponse('<html><head><title>News</title></head></html>'),
            'https://example.com:8080/feed' => new MockResponse(self::RSS, [
                'url' => 'https://example.com:8080/feed/',
            ]),
            'https://example.com:8080/rss' => new MockResponse('<html>not a feed</html>'),
            'https://example.com:8080/atom.xml' => new MockResponse(self::RSS),
            default => new MockResponse('', [
                'http_code' => 404,
            ]),
        });

        $feeds = new FeedDiscoveryService($client)->discover('https://example.com:8080/news');

        self::assertEquals([
            new DiscoveredFeed('https://example.com:8080/feed/', 'Blog posts'),
            new DiscoveredFeed('https://example.com:8080/atom.xml', 'Blog posts'),
        ], $feeds);
    }

    public function testFindsNothingWhenThePageCannotBeRead(): void
    {
        $client = new MockHttpClient(new MockResponse('', [
            'http_code' => 500,
        ]));

        self::assertSame([], new FeedDiscoveryService($client)->discover('https://example.com/'));
    }

    public function testFindsNothingOnAPageWithoutFeeds(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse('<html><body>Hello</body></html>'));

        self::assertSame([], new FeedDiscoveryService($client)->discover('https://example.com/'));
    }
}
