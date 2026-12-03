<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Service;

use App\Shared\AI\Entity\ModelCall;
use App\Shared\AI\Repository\ModelCallRepositoryInterface;
use App\Shared\AI\Service\ModelCallRecorder;
use App\Shared\AI\ValueObject\ModelCallStats;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ModelCallRecorder::class)]
final class ModelCallRecorderTest extends TestCase
{
    public function testRecordStoresTheCallAtTheCurrentTime(): void
    {
        $repository = $this->createMock(ModelCallRepositoryInterface::class);
        $repository->expects(self::once())->method('add')->with(self::callback(
            static fn (ModelCall $call): bool => $call->getModel() === 'a/model'
                && $call->getDurationMs() === 1234
                && $call->isSucceeded()
                && $call->getCalledAt()->format('Y-m-d H:i:s') === '2026-12-03 10:00:00'
                && $call->getId() === null,
        ));

        $this->recorder($repository)->record('a/model', 1234, true);
    }

    public function testANegativeDurationIsStoredAsZero(): void
    {
        $repository = $this->createMock(ModelCallRepositoryInterface::class);
        $repository->expects(self::once())->method('add')->with(self::callback(
            static fn (ModelCall $call): bool => $call->getDurationMs() === 0 && ! $call->isSucceeded(),
        ));

        $this->recorder($repository)->record('a/model', -5, false);
    }

    public function testAStorageErrorIsLoggedAndNotThrown(): void
    {
        $repository = $this->createStub(ModelCallRepositoryInterface::class);
        $repository->method('add')->willThrowException(new \RuntimeException('database gone'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Could not record the AI call of {model}: {error}', [
            'model' => 'a/model',
            'error' => 'database gone',
        ]);

        $this->recorder($repository, $logger)->record('a/model', 10, true);
    }

    public function testStatsCoverTheLastHours(): void
    {
        $repository = $this->createMock(ModelCallRepositoryInterface::class);
        $repository->expects(self::once())->method('findSince')
            ->with(new \DateTimeImmutable('2026-12-02 10:00:00'))
            ->willReturn([[
                'model' => 'a/model',
                'durationMs' => 800,
                'succeeded' => true,
            ]]);

        self::assertEquals([new ModelCallStats('a/model', 1, 0, 800, 800)], $this->recorder($repository)->statsForLastHours(24));
    }

    private function recorder(ModelCallRepositoryInterface $repository, ?LoggerInterface $logger = null): ModelCallRecorder
    {
        return new ModelCallRecorder($repository, new MockClock('2026-12-03 10:00:00'), $logger ?? new NullLogger());
    }
}
