<?php

declare(strict_types=1);

namespace App\Tests\Unit\Digest\Feed;

use App\Digest\Entity\DigestConfig;
use App\Digest\Entity\DigestLog;
use App\Digest\Feed\DigestAtomFeedBuilder;
use App\Shared\Feed\AtomDocument;
use App\Tests\Support\AtomSchema;
use App\Tests\Support\AtomXPath;
use App\User\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DigestAtomFeedBuilder::class)]
#[CoversClass(AtomDocument::class)]
final class DigestAtomFeedBuilderTest extends TestCase
{
    use AtomXPath;

    private const string FEED_URL = 'https://news.example/feeds/digests.atom';

    public function testADigestBecomesAnEntryWithHtmlContentAndItsArticleTitles(): void
    {
        $digest = $this->digest(3, 'Morning', '2026-12-03 07:00:00', 2, "## Tech\n\n**Chips** are short. <script>alert(1)</script> [x](javascript:alert(1))");
        $digest->setArticleTitles(['Chips are short', 'Fabs halt']);

        $xml = $this->build([$digest]);
        $xpath = $this->xpath($xml);

        self::assertSame([], AtomSchema::violations($xml));
        self::assertSame('Digests', $this->value($xpath, '/a:feed/a:title'));
        self::assertSame('2026-12-03T07:00:00+00:00', $this->value($xpath, '/a:feed/a:updated'));
        self::assertSame('https://news.example/digests', $this->value($xpath, '/a:feed/a:link[@rel="alternate"]/@href'));
        self::assertSame('tag:news.example,2026:digest/3', $this->value($xpath, '//a:entry/a:id'));
        self::assertSame('Morning, 3 Dec 2026 07:00', $this->value($xpath, '//a:entry/a:title'));
        self::assertSame('https://news.example/digests/log/3', $this->value($xpath, '//a:entry/a:link[@rel="alternate"]/@href'));
        self::assertSame('2026-12-03T07:00:00+00:00', $this->value($xpath, '//a:entry/a:published'));
        self::assertSame('2026-12-03T07:00:00+00:00', $this->value($xpath, '//a:entry/a:updated'));
        self::assertSame('News Aggregator', $this->value($xpath, '//a:entry/a:author/a:name'));
        self::assertSame('2 articles: Chips are short; Fabs halt', $this->value($xpath, '//a:entry/a:summary'));
        self::assertSame('html', $this->value($xpath, '//a:entry/a:content/@type'));
        $html = (string) $this->value($xpath, '//a:entry/a:content');
        self::assertStringContainsString('<h2>Tech</h2>', $html);
        self::assertStringContainsString('<strong>Chips</strong> are short.', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertSame('Morning', $this->value($xpath, '//a:entry/na:digest'));
        self::assertSame('2', $this->value($xpath, '//a:entry/na:article-count'));
    }

    public function testWithoutTitlesTheSummaryIsTheCountAndTheNewestDigestDatesTheFeed(): void
    {
        $older = $this->digest(1, 'Evening', '2026-12-02 19:00:00', 1, 'One.');
        $newer = $this->digest(2, 'Morning', '2026-12-03 07:00:00', 0, 'None.');

        $xml = $this->build([$newer, $older]);
        $xpath = $this->xpath($xml);

        self::assertSame([], AtomSchema::violations($xml));
        self::assertSame('2026-12-03T07:00:00+00:00', $this->value($xpath, '/a:feed/a:updated'));
        self::assertSame(['0 articles.', '1 article.'], $this->values($xpath, '//a:entry/a:summary'));
    }

    public function testADigestWithoutAUrlLinksToTheDigestPage(): void
    {
        $xml = new DigestAtomFeedBuilder()->build(
            [$this->digest(9, 'Noon', '2026-12-03 12:00:00', 1, 'One.')],
            'Digests',
            'https://news.example/digests',
            self::FEED_URL,
            new \DateTimeImmutable('2026-12-03 12:00:00+00:00'),
            [],
        );

        self::assertSame('https://news.example/digests', $this->value($this->xpath($xml), '//a:entry/a:link/@href'));
    }

    public function testWithoutDigestsTheFeedIsUpdatedNow(): void
    {
        $xml = $this->build([]);

        self::assertSame([], AtomSchema::violations($xml));
        self::assertSame('2026-12-03T12:00:00+00:00', $this->value($this->xpath($xml), '/a:feed/a:updated'));
    }

    /**
     * @param list<DigestLog> $digests
     */
    private function build(array $digests): string
    {
        return new DigestAtomFeedBuilder()->build(
            $digests,
            'Digests',
            'https://news.example/digests',
            self::FEED_URL,
            new \DateTimeImmutable('2026-12-03 12:00:00+00:00'),
            array_combine(
                array_map(static fn (DigestLog $digest): int => (int) $digest->getId(), $digests),
                array_map(static fn (DigestLog $digest): string => 'https://news.example/digests/log/' . (int) $digest->getId(), $digests),
            ),
        );
    }

    private function digest(int $id, string $name, string $generatedAt, int $count, string $content): DigestLog
    {
        $config = new DigestConfig($name, '0 7 * * *', new User('digests@example.com', 'x'), new \DateTimeImmutable('2026-12-01'));
        $digest = new DigestLog($config, new \DateTimeImmutable($generatedAt . '+00:00'), $count, $content, true);
        new \ReflectionProperty(DigestLog::class, 'id')->setValue($digest, $id);

        return $digest;
    }
}
