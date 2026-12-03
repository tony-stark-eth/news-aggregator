<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Platform;

use App\Shared\AI\Platform\ModelCooldownInterface;
use App\Shared\AI\Platform\ModelFailoverPlatform;
use App\Shared\AI\Service\ModelCallRecorderInterface;
use App\Shared\Service\QueueDepthServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\AI\Platform\Exception\RateLimitExceededException;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;
use Symfony\AI\Platform\Test\MockPlatformFactory;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ModelFailoverPlatform::class)]
final class ModelFailoverPlatformTest extends TestCase
{
    public function testPaidFallbackIsUsedWhenAllFreeModelsFail(): void
    {
        $paidPlatform = MockPlatformFactory::createPlatform('paid response');

        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->method('invoke')
            ->willReturnOnConsecutiveCalls(
                self::throwException(new \RuntimeException('Free model 1 failed')),
                self::throwException(new \RuntimeException('Free model 2 failed')),
                self::throwException(new \RuntimeException('Free model 3 failed')),
                $paidPlatform->invoke('paid/model', 'test'),
            );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::atLeastOnce())->method('info');

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a', 'free/model-b'],
            'paid/model',
            $logger,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('paid response', $result->asText());
    }

    public function testEachCallIsRecordedWithItsDuration(): void
    {
        $clock = new MockClock('2026-12-03 10:00:00');
        $innerPlatform = new ScriptedPlatform([
            'free/slow' => new \RuntimeException('timeout'),
            'free/fast' => 'answer',
        ], $clock, [
            'free/slow' => 2.5,
            'free/fast' => 0.4,
        ]);

        $recorded = [];
        $recorder = $this->createMock(ModelCallRecorderInterface::class);
        $recorder->expects(self::exactly(2))->method('record')
            ->willReturnCallback(static function (string $model, int $durationMs, bool $succeeded) use (&$recorded): void {
                $recorded[] = [$model, $durationMs, $succeeded];
            });

        $platform = new ModelFailoverPlatform($innerPlatform, ['free/fast'], callRecorder: $recorder, clock: $clock);

        self::assertSame('answer', $platform->invoke('free/slow', 'prompt')->asText());
        self::assertSame([['free/slow', 2500, false], ['free/fast', 400, true]], $recorded);
    }

    public function testACallSkippedForACooldownIsNotRecorded(): void
    {
        $cooldown = $this->createStub(ModelCooldownInterface::class);
        $cooldown->method('isCoolingDown')->willReturnCallback(static fn (string $key): bool => $key === 'free/cold');
        $innerPlatform = $this->createStub(PlatformInterface::class);
        $innerPlatform->method('invoke')->willReturn(MockPlatformFactory::createPlatform('answer')->invoke('free/warm', 'test'));

        $recorder = $this->createMock(ModelCallRecorderInterface::class);
        $recorder->expects(self::once())->method('record')->with('free/warm', 0, true);

        $platform = new ModelFailoverPlatform($innerPlatform, ['free/warm'], cooldown: $cooldown, callRecorder: $recorder, clock: new MockClock());

        self::assertSame('answer', $platform->invoke('free/cold', 'prompt')->asText());
    }

    public function testAModelObjectContributesItsNameToTheChain(): void
    {
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::once())->method('invoke')
            ->with('openrouter/free', 'test prompt')
            ->willReturn(MockPlatformFactory::createPlatform('answer')->invoke('openrouter/free', 'test'));

        $platform = new ModelFailoverPlatform($innerPlatform);

        $result = $platform->invoke(new Model('openrouter/free'), 'test prompt');

        self::assertSame('answer', $result->asText());
    }

    public function testAToolCallAnswerIsNotAFailure(): void
    {
        $toolCall = new ToolCallResult([new ToolCall('call-1', 'article_search', [
            'query' => 'Germany',
        ])]);

        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::once())->method('invoke')
            ->with('free/tool-model')
            ->willReturn(MockPlatformFactory::createPlatform([
                'free/tool-model' => $toolCall,
            ])->invoke('free/tool-model', 'test'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('info');

        $platform = new ModelFailoverPlatform($innerPlatform, ['free/other-model'], logger: $logger);

        $result = $platform->invoke('free/tool-model', 'Find one article about Germany');

        self::assertSame($toolCall, $result->getResult());
        self::assertSame('free/tool-model', $result->getMetadata()->get('actual_model'));
    }

    public function testPaidFallbackSkippedWhenEnvVarEmpty(): void
    {
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->method('invoke')
            ->willThrowException(new \RuntimeException('Model failed'));

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a'],
            '',
        );

        $this->expectException(\RuntimeException::class);
        $platform->invoke('openrouter/free', 'test prompt');
    }

    public function testPaidFallbackNotTriedWhenFreeModelSucceeds(): void
    {
        $platform = new ModelFailoverPlatform(
            MockPlatformFactory::createPlatform('free response'),
            ['free/model-a'],
            'paid/model',
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('free response', $result->asText());
    }

    public function testFreeTierQuotaSkipsTheOtherFreeModelsButTriesThePaidOne(): void
    {
        $inner = new ScriptedPlatform([
            'openrouter/free' => new RateLimitExceededException(null, 'Rate limit exceeded: free-models-per-day. Add 10 credits to unlock 1000 free model requests per day'),
            'paid/model' => 'paid response',
        ]);
        $cooldown = new FakeModelCooldown();
        $platform = new ModelFailoverPlatform($inner, ['free/model-a:free', 'free/model-b:free'], 'paid/model', cooldown: $cooldown);

        self::assertSame('paid response', $platform->invoke('openrouter/free', 'test prompt')->asText());
        self::assertSame(['openrouter/free', 'paid/model'], $inner->invoked());
        self::assertSame([
            ModelFailoverPlatform::FREE_TIER => ModelFailoverPlatform::DAILY_QUOTA_COOLDOWN_SECONDS,
        ], $cooldown->cooledDown());
    }

    public function testFreeTierQuotaWithoutPaidModelFailsWithTheRateLimit(): void
    {
        $inner = new ScriptedPlatform([
            'openrouter/free' => new RateLimitExceededException(null, 'Rate limit exceeded: free-models-per-min.'),
        ]);
        $cooldown = new FakeModelCooldown();
        $platform = new ModelFailoverPlatform($inner, ['free/model-a:free'], cooldown: $cooldown);

        self::assertStringContainsString('free-models-per-min', $this->rateLimitOf($platform, 'openrouter/free')->getMessage());
        self::assertSame(['openrouter/free'], $inner->invoked());
        self::assertSame([
            ModelFailoverPlatform::FREE_TIER => ModelFailoverPlatform::DEFAULT_COOLDOWN_SECONDS,
        ], $cooldown->cooledDown());
    }

    public function testFreeTierQuotaWorksWithinOneCallWithoutACooldownStore(): void
    {
        $inner = new ScriptedPlatform([
            'openrouter/free' => new RateLimitExceededException(null, 'Rate limit exceeded: free-models-per-min.'),
            'paid/model' => 'paid response',
        ]);
        $platform = new ModelFailoverPlatform($inner, ['free/model-a:free'], 'paid/model');

        self::assertSame('paid response', $platform->invoke('openrouter/free', 'test prompt')->asText());
        self::assertSame(['openrouter/free', 'paid/model'], $inner->invoked());
    }

    public function testAModelRateLimitedUpstreamCoolsDownAloneAndTheChainGoesOn(): void
    {
        $inner = new ScriptedPlatform([
            'free/model-a:free' => new RateLimitExceededException(30, 'free/model-a:free is temporarily rate-limited upstream.'),
            'free/model-b:free' => 'model b',
        ]);
        $cooldown = new FakeModelCooldown();
        $platform = new ModelFailoverPlatform($inner, ['free/model-b:free'], cooldown: $cooldown);

        self::assertSame('model b', $platform->invoke('free/model-a:free', 'test prompt')->asText());
        self::assertSame([
            'free/model-a:free' => 30,
        ], $cooldown->cooledDown());
    }

    public function testRetryAfterIsCappedAtOneDay(): void
    {
        $inner = new ScriptedPlatform([
            'vendor/model' => new RateLimitExceededException(200000, 'upstream'),
        ]);
        $cooldown = new FakeModelCooldown();

        self::assertStringContainsString('upstream', $this->rateLimitOf(new ModelFailoverPlatform($inner, cooldown: $cooldown), 'vendor/model')->getMessage());

        self::assertSame([
            'vendor/model' => ModelFailoverPlatform::MAX_COOLDOWN_SECONDS,
        ], $cooldown->cooledDown());
    }

    public function testAModelCoolingDownIsNotRequested(): void
    {
        $inner = new ScriptedPlatform([
            'free/model-b:free' => 'model b',
        ]);
        $platform = new ModelFailoverPlatform($inner, ['free/model-b:free'], cooldown: new FakeModelCooldown(['free/model-a:free']));

        self::assertSame('model b', $platform->invoke('free/model-a:free', 'test prompt')->asText());
        self::assertSame(['free/model-b:free'], $inner->invoked());
    }

    public function testACoolingFreeTierSkipsEveryFreeModelButNotThePaidOne(): void
    {
        $inner = new ScriptedPlatform([
            'paid/model' => 'paid response',
        ]);
        $cooldown = new FakeModelCooldown([ModelFailoverPlatform::FREE_TIER]);
        $platform = new ModelFailoverPlatform($inner, ['free/model-a:free'], 'paid/model', cooldown: $cooldown);

        self::assertSame('paid response', $platform->invoke('openrouter/free', 'test prompt')->asText());
        self::assertSame(['paid/model'], $inner->invoked());
    }

    public function testAChainThatIsCoolingDownCompletelyFailsWithoutARequest(): void
    {
        $inner = new ScriptedPlatform([]);
        $cooldown = new FakeModelCooldown([ModelFailoverPlatform::FREE_TIER]);
        $platform = new ModelFailoverPlatform($inner, ['free/model-a:free'], cooldown: $cooldown);

        self::assertSame(
            'Rate limit exceeded. Every model of the failover chain is cooling down after a rate limit.',
            $this->rateLimitOf($platform, 'openrouter/free')->getMessage(),
        );
        self::assertSame([], $inner->invoked());
    }

    public function testAnUpstreamRateLimitWithoutACooldownStoreGoesOnWithTheNextModel(): void
    {
        $inner = new ScriptedPlatform([
            'free/model-a:free' => new RateLimitExceededException(null, 'rate-limited upstream'),
            'free/model-b:free' => 'model b',
        ]);

        $platform = new ModelFailoverPlatform($inner, ['free/model-b:free']);

        self::assertSame('model b', $platform->invoke('free/model-a:free', 'test prompt')->asText());
    }

    public function testARetryAfterOfOneSecondIsKept(): void
    {
        $inner = new ScriptedPlatform([
            'vendor/model' => new RateLimitExceededException(1, 'upstream'),
        ]);
        $cooldown = new FakeModelCooldown();

        self::assertStringContainsString('upstream', $this->rateLimitOf(new ModelFailoverPlatform($inner, cooldown: $cooldown), 'vendor/model')->getMessage());
        self::assertSame([
            'vendor/model' => 1,
        ], $cooldown->cooledDown());
    }

    public function testSkippingAndTheFreeTierQuotaAreLogged(): void
    {
        $inner = new ScriptedPlatform([
            'openrouter/free' => new RateLimitExceededException(null, 'Rate limit exceeded: free-models-per-min.'),
            'paid/model' => 'paid response',
        ]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')
            ->with('Free model quota of the account reached, free models skipped for {seconds} s', [
                'seconds' => ModelFailoverPlatform::DEFAULT_COOLDOWN_SECONDS,
            ]);
        $logger->expects(self::once())->method('debug')
            ->with('Model {model} skipped: cooling down after a rate limit', [
                'model' => 'free/model-a:free',
            ]);

        $platform = new ModelFailoverPlatform($inner, ['free/model-a:free'], 'paid/model', $logger);

        self::assertSame('paid response', $platform->invoke('openrouter/free', 'test prompt')->asText());
    }

    public function testNonRateLimitExceptionContinuesChain(): void
    {
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::exactly(3))->method('invoke')
            ->willReturnOnConsecutiveCalls(
                self::throwException(new \RuntimeException('Some error with Rate limit in message')),
                self::throwException(new \RuntimeException('Another error')),
                MockPlatformFactory::createPlatform('paid response')->invoke('paid/model', 'test'),
            );

        $logger = $this->createStub(LoggerInterface::class);

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a'],
            'paid/model',
            $logger,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('paid response', $result->asText());
    }

    // --- Queue-aware routing tests ---

    public function testQueueBelowAccelerateThresholdUsesFullChain(): void
    {
        $queueDepth = $this->createMock(QueueDepthServiceInterface::class);
        $queueDepth->expects(self::once())->method('getEnrichQueueDepth')->willReturn(10);

        // All 4 models should be tried: primary + 2 free fallbacks + paid
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::exactly(4))->method('invoke')
            ->willReturnOnConsecutiveCalls(
                self::throwException(new \RuntimeException('fail 1')),
                self::throwException(new \RuntimeException('fail 2')),
                self::throwException(new \RuntimeException('fail 3')),
                MockPlatformFactory::createPlatform('paid response')->invoke('paid/model', 'test'),
            );

        $logger = $this->createStub(LoggerInterface::class);

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a', 'free/model-b'],
            'paid/model',
            $logger,
            $queueDepth,
            20,
            50,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('paid response', $result->asText());
    }

    public function testQueueAtAccelerateThresholdTriesPrimaryFreeThenPaid(): void
    {
        $queueDepth = $this->createMock(QueueDepthServiceInterface::class);
        $queueDepth->expects(self::once())->method('getEnrichQueueDepth')->willReturn(20);

        // Only 2 models: primary free + paid (free fallbacks skipped)
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::exactly(2))->method('invoke')
            ->willReturnOnConsecutiveCalls(
                self::throwException(new \RuntimeException('free failed')),
                MockPlatformFactory::createPlatform('paid response')->invoke('paid/model', 'test'),
            );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::atLeastOnce())->method('info')
            ->with(
                self::callback(static fn (string $msg): bool => str_contains($msg, 'Queue depth') || str_contains($msg, 'failed')),
                self::callback(static fn (array $ctx): bool => isset($ctx['depth']) || isset($ctx['model'])),
            );

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a', 'free/model-b'],
            'paid/model',
            $logger,
            $queueDepth,
            20,
            50,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('paid response', $result->asText());
    }

    public function testQueueAboveAccelerateBelowSkipUsesAcceleratedChain(): void
    {
        $queueDepth = $this->createMock(QueueDepthServiceInterface::class);
        $queueDepth->expects(self::once())->method('getEnrichQueueDepth')->willReturn(35);

        // Accelerated: primary free succeeds, paid never tried
        $innerPlatform = MockPlatformFactory::createPlatform('free response');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')
            ->with(
                self::callback(static fn (string $msg): bool => str_contains($msg, 'accelerating')),
                self::callback(static fn (array $ctx): bool => $ctx['depth'] === 35 && $ctx['threshold'] === 20),
            );

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a', 'free/model-b'],
            'paid/model',
            $logger,
            $queueDepth,
            20,
            50,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('free response', $result->asText());
    }

    public function testQueueAtSkipFreeThresholdUsesPaidDirectly(): void
    {
        $queueDepth = $this->createMock(QueueDepthServiceInterface::class);
        $queueDepth->expects(self::once())->method('getEnrichQueueDepth')->willReturn(50);

        // Only paid model tried — exactly 1 invoke
        $paidResult = MockPlatformFactory::createPlatform('paid response')->invoke('paid/model', 'test');
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::once())->method('invoke')
            ->with('paid/model', 'test prompt', [])
            ->willReturn($paidResult);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')
            ->with(
                self::callback(static fn (string $msg): bool => str_contains($msg, 'skipping free models')),
                self::callback(static fn (array $ctx): bool => $ctx['depth'] === 50 && $ctx['threshold'] === 50),
            );

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a', 'free/model-b'],
            'paid/model',
            $logger,
            $queueDepth,
            20,
            50,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('paid response', $result->asText());
    }

    public function testQueueAboveSkipFreeThresholdUsesPaidDirectly(): void
    {
        $queueDepth = $this->createMock(QueueDepthServiceInterface::class);
        $queueDepth->expects(self::once())->method('getEnrichQueueDepth')->willReturn(365);

        $paidResult = MockPlatformFactory::createPlatform('paid response')->invoke('paid/model', 'test');
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::once())->method('invoke')
            ->with('paid/model', 'test prompt', [])
            ->willReturn($paidResult);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')
            ->with(
                self::callback(static fn (string $msg): bool => str_contains($msg, 'skipping free models')),
                self::callback(static fn (array $ctx): bool => $ctx['depth'] === 365 && $ctx['threshold'] === 50),
            );

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a', 'free/model-b'],
            'paid/model',
            $logger,
            $queueDepth,
            20,
            50,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('paid response', $result->asText());
    }

    public function testQueueAwareRoutingDisabledWhenNoPaidModel(): void
    {
        $queueDepth = $this->createMock(QueueDepthServiceInterface::class);
        $queueDepth->expects(self::never())->method('getEnrichQueueDepth');

        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->method('invoke')
            ->willThrowException(new \RuntimeException('all failed'));

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a'],
            '',
            new NullLogger(),
            $queueDepth,
        );

        $this->expectException(\RuntimeException::class);
        $platform->invoke('openrouter/free', 'test prompt');
    }

    public function testQueueAwareRoutingDisabledWhenNoQueueService(): void
    {
        // No queue service = null → full chain used
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::exactly(3))->method('invoke')
            ->willReturnOnConsecutiveCalls(
                self::throwException(new \RuntimeException('fail 1')),
                self::throwException(new \RuntimeException('fail 2')),
                MockPlatformFactory::createPlatform('paid response')->invoke('paid/model', 'test'),
            );

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a'],
            'paid/model',
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('paid response', $result->asText());
    }

    public function testQueueAtExactlyBoundaryBelowAccelerate(): void
    {
        // queue=19, threshold=20 → normal chain
        $queueDepth = $this->createMock(QueueDepthServiceInterface::class);
        $queueDepth->expects(self::once())->method('getEnrichQueueDepth')->willReturn(19);

        // All 3 models tried: primary + free-a + paid
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::exactly(3))->method('invoke')
            ->willReturnOnConsecutiveCalls(
                self::throwException(new \RuntimeException('fail 1')),
                self::throwException(new \RuntimeException('fail 2')),
                MockPlatformFactory::createPlatform('paid response')->invoke('paid/model', 'test'),
            );

        $logger = $this->createStub(LoggerInterface::class);

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a'],
            'paid/model',
            $logger,
            $queueDepth,
            20,
            50,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('paid response', $result->asText());
    }

    public function testQueueAtExactlyBoundaryBetweenAccelerateAndSkip(): void
    {
        // queue=49, threshold accelerate=20, skip=50 → accelerated (primary + paid)
        $queueDepth = $this->createMock(QueueDepthServiceInterface::class);
        $queueDepth->expects(self::once())->method('getEnrichQueueDepth')->willReturn(49);

        // Only 2 models: primary free + paid
        $innerPlatform = $this->createMock(PlatformInterface::class);
        $innerPlatform->expects(self::exactly(2))->method('invoke')
            ->willReturnOnConsecutiveCalls(
                self::throwException(new \RuntimeException('free failed')),
                MockPlatformFactory::createPlatform('paid response')->invoke('paid/model', 'test'),
            );

        $logger = $this->createStub(LoggerInterface::class);

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a', 'free/model-b'],
            'paid/model',
            $logger,
            $queueDepth,
            20,
            50,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('paid response', $result->asText());
    }

    public function testQueueZeroUsesFullChain(): void
    {
        $queueDepth = $this->createMock(QueueDepthServiceInterface::class);
        $queueDepth->expects(self::once())->method('getEnrichQueueDepth')->willReturn(0);

        $innerPlatform = MockPlatformFactory::createPlatform('free response');

        $platform = new ModelFailoverPlatform(
            $innerPlatform,
            ['free/model-a'],
            'paid/model',
            new NullLogger(),
            $queueDepth,
            20,
            50,
        );

        $result = $platform->invoke('openrouter/free', 'test prompt');

        self::assertSame('free response', $result->asText());
    }

    /**
     * @param non-empty-string $model
     */
    private function rateLimitOf(ModelFailoverPlatform $platform, string $model): RateLimitExceededException
    {
        try {
            $platform->invoke($model, 'test prompt');
        } catch (RateLimitExceededException $e) {
            return $e;
        }

        self::fail('Expected a rate limit to reach the caller');
    }
}
