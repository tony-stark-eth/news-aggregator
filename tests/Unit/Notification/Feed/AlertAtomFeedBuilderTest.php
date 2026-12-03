<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\Feed;

use App\Article\Entity\Article;
use App\Notification\Entity\AlertRule;
use App\Notification\Entity\NotificationLog;
use App\Notification\Feed\AlertAtomFeedBuilder;
use App\Notification\ValueObject\AlertRuleType;
use App\Notification\ValueObject\AlertUrgency;
use App\Shared\Entity\Category;
use App\Shared\Feed\AtomDocument;
use App\Source\Entity\Source;
use App\Tests\Support\AtomSchema;
use App\Tests\Support\AtomXPath;
use App\User\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AlertAtomFeedBuilder::class)]
#[CoversClass(AtomDocument::class)]
final class AlertAtomFeedBuilderTest extends TestCase
{
    use AtomXPath;

    private const string FEED_URL = 'https://news.example/feeds/alerts.atom';

    public function testAnAiMatchCarriesRuleExplanationAndSeverity(): void
    {
        $rule = $this->rule('Chip shortage', AlertUrgency::High);
        $match = $this->match(7, $rule, $this->article(42, 'TSMC halts a fab', 'A fab stops.'), 'ai', '2026-12-03 09:30:00');
        $match->setAiSeverity(8);
        $match->setAiExplanation('  Supply of chips is at risk.  ');

        $xml = $this->build([$match]);
        $xpath = $this->xpath($xml);

        self::assertSame([], AtomSchema::violations($xml));
        self::assertSame(self::FEED_URL, $this->value($xpath, '/a:feed/a:id'));
        self::assertSame('Alert matches', $this->value($xpath, '/a:feed/a:title'));
        self::assertSame('2026-12-03T09:30:00+00:00', $this->value($xpath, '/a:feed/a:updated'));
        self::assertSame('https://news.example/alerts', $this->value($xpath, '/a:feed/a:link[@rel="alternate"]/@href'));
        self::assertSame('tag:news.example,2026:alert-match/7', $this->value($xpath, '//a:entry/a:id'));
        self::assertSame('Chip shortage: TSMC halts a fab', $this->value($xpath, '//a:entry/a:title'));
        self::assertSame('https://example.com/42', $this->value($xpath, '//a:entry/a:link[@rel="alternate"]/@href'));
        self::assertSame('2026-12-03T09:30:00+00:00', $this->value($xpath, '//a:entry/a:published'));
        self::assertSame('2026-12-03T09:30:00+00:00', $this->value($xpath, '//a:entry/a:updated'));
        self::assertSame('Heise', $this->value($xpath, '//a:entry/a:author/a:name'));
        self::assertSame('Supply of chips is at risk.', $this->value($xpath, '//a:entry/a:summary'));
        self::assertSame('Tech', $this->value($xpath, '//a:entry/a:category[@term="tech"]/@label'));
        self::assertSame('Chip shortage', $this->value($xpath, '//a:entry/na:alert-rule'));
        self::assertSame('high', $this->value($xpath, '//a:entry/na:urgency'));
        self::assertSame('ai', $this->value($xpath, '//a:entry/na:match-type'));
        self::assertSame('8', $this->value($xpath, '//a:entry/na:severity'));
        self::assertSame('Heise', $this->value($xpath, '//a:entry/na:source'));
        self::assertStringContainsString('<na:urgency>high</na:urgency>', $xml);
    }

    public function testAKeywordMatchFallsBackToTheArticleSummaryThenItsTitle(): void
    {
        $rule = $this->rule('Rust', AlertUrgency::Low);
        $withSummary = $this->match(2, $rule, $this->article(5, 'Rust 2.0', 'A new edition.'), 'keyword', '2026-12-03 10:00:00');
        $withSummary->setAiExplanation(' ');
        $withoutSummary = $this->match(1, $rule, $this->article(4, 'Rust 1.99', null), 'keyword', '2026-12-03 08:00:00');

        $xml = $this->build([$withSummary, $withoutSummary]);
        $xpath = $this->xpath($xml);

        self::assertSame([], AtomSchema::violations($xml));
        self::assertSame('2026-12-03T10:00:00+00:00', $this->value($xpath, '/a:feed/a:updated'));
        self::assertSame(['A new edition.', 'Rust 1.99'], $this->values($xpath, '//a:entry/a:summary'));
        self::assertSame([], $this->values($xpath, '//a:entry/na:severity'));
        self::assertSame(['low', 'low'], $this->values($xpath, '//a:entry/na:urgency'));
    }

    public function testWithoutMatchesTheFeedIsUpdatedNow(): void
    {
        $xml = $this->build([]);

        self::assertSame([], AtomSchema::violations($xml));
        self::assertSame('2026-12-03T12:00:00+00:00', $this->value($this->xpath($xml), '/a:feed/a:updated'));
        self::assertSame([], $this->values($this->xpath($xml), '//a:entry'));
    }

    /**
     * @param list<NotificationLog> $matches
     */
    private function build(array $matches): string
    {
        return new AlertAtomFeedBuilder()->build(
            $matches,
            'Alert matches',
            'https://news.example/alerts',
            self::FEED_URL,
            new \DateTimeImmutable('2026-12-03 12:00:00+00:00'),
        );
    }

    private function rule(string $name, AlertUrgency $urgency): AlertRule
    {
        $rule = new AlertRule($name, AlertRuleType::Both, new User('alerts@example.com', 'x'), new \DateTimeImmutable('2026-12-01'));
        $rule->setUrgency($urgency);

        return $rule;
    }

    private function article(int $id, string $title, ?string $summary): Article
    {
        $category = new Category('Tech', 'tech', 1, '#3B82F6');
        $source = new Source('Heise', 'https://example.com/heise.xml', $category, new \DateTimeImmutable('2026-12-03 08:00:00'));
        $article = new Article($title, 'https://example.com/' . $id, $source, new \DateTimeImmutable('2026-12-03 08:30:00+00:00'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);
        $article->setCategory($category);
        $article->setSummary($summary);

        return $article;
    }

    private function match(int $id, AlertRule $rule, Article $article, string $type, string $sentAt): NotificationLog
    {
        $match = new NotificationLog($rule, $article, $type, true, new \DateTimeImmutable($sentAt . '+00:00'));
        new \ReflectionProperty(NotificationLog::class, 'id')->setValue($match, $id);

        return $match;
    }
}
