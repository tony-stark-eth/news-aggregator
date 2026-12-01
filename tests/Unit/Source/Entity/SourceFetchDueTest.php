<?php

declare(strict_types=1);

namespace App\Tests\Unit\Source\Entity;

use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Source::class)]
#[UsesClass(Category::class)]
final class SourceFetchDueTest extends TestCase
{
    private const int DEFAULT_INTERVAL = 60;

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-02 12:00:00');
    }

    public function testANeverFetchedSourceIsDue(): void
    {
        self::assertTrue($this->source()->isFetchDue($this->now, self::DEFAULT_INTERVAL));
    }

    public function testADisabledSourceIsNeverDue(): void
    {
        $source = $this->source();
        $source->setEnabled(false);

        self::assertFalse($source->isFetchDue($this->now, self::DEFAULT_INTERVAL));
    }

    public function testDueExactlyWhenTheIntervalHasPassedSinceTheLastFetch(): void
    {
        $source = $this->source();
        $source->recordSuccess($this->now->modify('-60 minutes'));

        self::assertTrue($source->isFetchDue($this->now, self::DEFAULT_INTERVAL));
        self::assertFalse($source->isFetchDue($this->now->modify('-1 second'), self::DEFAULT_INTERVAL));
    }

    public function testAFailedFetchCountsAsAnAttempt(): void
    {
        $source = $this->source();
        $source->recordSuccess($this->now->modify('-3 hours'));
        $source->recordFailure('HTTP 500', $this->now->modify('-10 minutes'));

        self::assertFalse($source->isFetchDue($this->now, self::DEFAULT_INTERVAL), 'a failing source is retried after its interval, not every minute');
    }

    public function testAQueuedFetchIsNotQueuedAgain(): void
    {
        $source = $this->source();
        $source->markFetchRequested($this->now->modify('-1 minute'));

        self::assertSame('2026-12-02 11:59:00', $source->getFetchRequestedAt()?->format('Y-m-d H:i:s'));
        self::assertFalse($source->isFetchDue($this->now, self::DEFAULT_INTERVAL));
        self::assertTrue($source->isFetchDue($this->now->modify('+59 minutes'), self::DEFAULT_INTERVAL));
    }

    public function testTheLatestAttemptCounts(): void
    {
        $source = $this->source();
        $source->markFetchRequested($this->now->modify('-2 hours'));
        $source->recordSuccess($this->now->modify('-30 minutes'));

        self::assertFalse($source->isFetchDue($this->now, self::DEFAULT_INTERVAL));
    }

    public function testTheSourceIntervalComesFirst(): void
    {
        $category = $this->category(30);
        $source = $this->source($category);
        $source->setFetchIntervalMinutes(10);
        $source->recordSuccess($this->now->modify('-10 minutes'));

        self::assertSame(10, $source->getEffectiveFetchIntervalMinutes(self::DEFAULT_INTERVAL));
        self::assertTrue($source->isFetchDue($this->now, self::DEFAULT_INTERVAL));
    }

    public function testThenTheCategoryInterval(): void
    {
        $source = $this->source($this->category(30));
        $source->recordSuccess($this->now->modify('-30 minutes'));

        self::assertSame(30, $source->getEffectiveFetchIntervalMinutes(self::DEFAULT_INTERVAL));
        self::assertTrue($source->isFetchDue($this->now, self::DEFAULT_INTERVAL));
        self::assertFalse($source->isFetchDue($this->now->modify('-1 minute'), self::DEFAULT_INTERVAL));
    }

    public function testThenTheDefaultInterval(): void
    {
        $source = $this->source();
        $source->recordSuccess($this->now->modify('-15 minutes'));

        self::assertSame(15, $source->getEffectiveFetchIntervalMinutes(15));
        self::assertTrue($source->isFetchDue($this->now, 15));
        self::assertFalse($source->isFetchDue($this->now, 16));
    }

    private function source(?Category $category = null): Source
    {
        return new Source('Feed', 'https://example.com/feed', $category ?? $this->category(null), $this->now->modify('-1 day'));
    }

    private function category(?int $intervalMinutes): Category
    {
        $category = new Category('Tech', 'tech', 10, '#3B82F6');
        $category->setFetchIntervalMinutes($intervalMinutes);

        return $category;
    }
}
