<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Service;

use App\Chat\Service\EmbeddingBreaker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(EmbeddingBreaker::class)]
final class EmbeddingBreakerTest extends TestCase
{
    private const string MODEL = 'vendor/embed-model:free';

    private ArrayAdapter $cache;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->cache = new ArrayAdapter();
        $this->clock = new MockClock('2026-12-01 10:00:00');
    }

    public function testNotPausedWithoutFailures(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('debug');

        self::assertFalse($this->breaker($logger)->isPaused(self::MODEL));
    }

    public function testFourFailuresDoNotPause(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');
        $breaker = $this->breaker($logger);

        $this->recordFailures($breaker, 4);

        self::assertFalse($breaker->isPaused(self::MODEL));
    }

    public function testFifthFailureStartsPauseWithOneWarning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')
            ->with(
                'Embedding model {model} paused for {minutes} minutes after {failures} consecutive failures',
                self::callback(static fn (array $ctx): bool => $ctx === [
                    'model' => self::MODEL,
                    'minutes' => 15,
                    'failures' => 5,
                ]),
            );
        $breaker = $this->breaker($logger);

        $this->recordFailures($breaker, 5);

        self::assertTrue($breaker->isPaused(self::MODEL));
    }

    public function testPausedCheckLogsDebugWithPauseEnd(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')
            ->with(
                'Embedding skipped: {model} is paused after repeated failures',
                self::callback(fn (array $ctx): bool => $ctx === [
                    'model' => self::MODEL,
                    'paused_until' => $this->clock->now()->getTimestamp() + 900,
                ]),
            );
        $breaker = $this->breaker($logger);
        $this->recordFailures($breaker, 5);

        self::assertTrue($breaker->isPaused(self::MODEL));
    }

    public function testPauseEndsAfterFifteenMinutes(): void
    {
        $breaker = $this->breaker();
        $this->recordFailures($breaker, 5);

        $this->clock->modify('+899 seconds');
        self::assertTrue($breaker->isPaused(self::MODEL));

        $this->clock->modify('+1 second');
        self::assertFalse($breaker->isPaused(self::MODEL));
    }

    public function testCounterStartsFreshAfterPause(): void
    {
        $breaker = $this->breaker();
        $this->recordFailures($breaker, 5);
        $this->clock->modify('+15 minutes');

        $this->recordFailures($breaker, 4);
        self::assertFalse($breaker->isPaused(self::MODEL));

        $this->recordFailures($breaker, 1);
        self::assertTrue($breaker->isPaused(self::MODEL));
    }

    public function testSuccessResetsCounter(): void
    {
        $breaker = $this->breaker();
        $this->recordFailures($breaker, 4);
        $breaker->recordSuccess(self::MODEL);
        $this->recordFailures($breaker, 4);

        self::assertFalse($breaker->isPaused(self::MODEL));
    }

    public function testSuccessLiftsPause(): void
    {
        $breaker = $this->breaker();
        $this->recordFailures($breaker, 5);
        $breaker->recordSuccess(self::MODEL);

        self::assertFalse($breaker->isPaused(self::MODEL));
    }

    public function testPauseIsPerModel(): void
    {
        $breaker = $this->breaker();
        $this->recordFailures($breaker, 5);

        self::assertTrue($breaker->isPaused(self::MODEL));
        self::assertFalse($breaker->isPaused('vendor/other-model:free'));
    }

    public function testStateIsStoredUnderHashedKeyWithOneHourTtl(): void
    {
        $item = $this->createMock(CacheItemInterface::class);
        $item->method('isHit')->willReturn(false);
        $item->expects(self::once())->method('set')->with([
            'failures' => 1,
            'paused_until' => null,
        ]);
        $item->expects(self::once())->method('expiresAfter')->with(3600);

        $cache = $this->createMock(CacheItemPoolInterface::class);
        $cache->expects(self::exactly(2))->method('getItem')
            ->with('embedding_breaker_' . hash('xxh128', self::MODEL))
            ->willReturn($item);
        $cache->expects(self::once())->method('save')->with($item);

        new EmbeddingBreaker($cache, $this->clock, $this->createStub(LoggerInterface::class))->recordFailure(self::MODEL);
    }

    public function testNoDimensionMismatchByDefault(): void
    {
        self::assertNull($this->breaker()->dimensionMismatch(self::MODEL));
    }

    public function testDimensionMismatchIsKeptPerModelUnderAHashedKey(): void
    {
        $breaker = $this->breaker();

        $breaker->recordDimensionMismatch(self::MODEL, 768);

        self::assertSame(768, $breaker->dimensionMismatch(self::MODEL));
        self::assertNull($breaker->dimensionMismatch('other/model'));

        $item = $this->cache->getItem('embedding_dimensions_' . hash('xxh128', self::MODEL));
        self::assertTrue($item->isHit());
        self::assertSame(768, $item->get());
    }

    public function testSuccessForgetsTheDimensionMismatch(): void
    {
        $breaker = $this->breaker();
        $breaker->recordDimensionMismatch(self::MODEL, 768);
        $breaker->recordDimensionMismatch('other/model', 1024);

        $breaker->recordSuccess(self::MODEL);

        self::assertNull($breaker->dimensionMismatch(self::MODEL));
        self::assertSame(1024, $breaker->dimensionMismatch('other/model'));
    }

    public function testAStoredValueThatIsNoNumberCountsAsNoMismatch(): void
    {
        $item = $this->cache->getItem('embedding_dimensions_' . hash('xxh128', self::MODEL));
        $item->set('768');
        $this->cache->save($item);

        self::assertNull($this->breaker()->dimensionMismatch(self::MODEL));
    }

    private function recordFailures(EmbeddingBreaker $breaker, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $breaker->recordFailure(self::MODEL);
        }
    }

    private function breaker(?LoggerInterface $logger = null): EmbeddingBreaker
    {
        return new EmbeddingBreaker($this->cache, $this->clock, $logger ?? $this->createStub(LoggerInterface::class));
    }
}
