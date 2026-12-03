<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Service;

use App\Chat\Service\EmbeddingBreaker;
use App\Chat\Service\EmbeddingBreakerInterface;
use App\Chat\Service\EmbeddingService;
use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Service\ModelQualityTrackerInterface;
use App\Shared\AI\ValueObject\ModelQualityCategory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(EmbeddingService::class)]
#[UsesClass(EmbeddingBreaker::class)]
#[UsesClass(ModelQualityCategory::class)]
final class EmbeddingServiceTest extends TestCase
{
    private const string MODEL = 'vendor/embed-model:free';

    public function testGetModelReturnsConfiguredModel(): void
    {
        $service = $this->createService(new MockHttpClient());

        self::assertSame(self::MODEL, $service->getModel());
    }

    public function testEmbedSendsConfiguredModelAndReturnsVector(): void
    {
        $expectedEmbedding = array_fill(0, EmbeddingService::DIMENSIONS, 0.1);
        $captured = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$captured, $expectedEmbedding): MockResponse {
            $captured = [
                'method' => $method,
                'url' => $url,
                'options' => $options,
            ];

            return self::vectorResponse($expectedEmbedding);
        });

        $breaker = $this->createMock(EmbeddingBreakerInterface::class);
        $breaker->expects(self::once())->method('isPaused')->with(self::MODEL)->willReturn(false);
        $breaker->expects(self::once())->method('recordSuccess')->with(self::MODEL);
        $breaker->expects(self::never())->method('recordFailure');

        $tracker = $this->createMock(ModelQualityTrackerInterface::class);
        $tracker->expects(self::once())->method('recordAcceptance')
            ->with(self::MODEL, ModelQualityCategory::Embedding);
        $tracker->expects(self::never())->method('recordRejection');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')
            ->with(
                'Generated embedding via {model} ({dimensions}d)',
                self::callback(static fn (array $ctx): bool => $ctx['model'] === self::MODEL && $ctx['dimensions'] === 2048),
            );

        $result = $this->createService($httpClient, $breaker, $tracker, $logger)->embed('  test text  ');

        self::assertSame($expectedEmbedding, $result);
        self::assertSame('POST', $captured['method']);
        self::assertSame('https://openrouter.ai/api/v1/embeddings', $captured['url']);
        /** @var array{body: string, normalized_headers: array<string, list<string>>} $options */
        $options = $captured['options'];
        self::assertSame([
            'model' => self::MODEL,
            'input' => 'test text',
        ], json_decode($options['body'], true, 512, JSON_THROW_ON_ERROR));
        self::assertSame(['Authorization: Bearer test-api-key'], $options['normalized_headers']['authorization']);
    }

    public function testAnOwnEndpointGetsItsEmbeddingModelWithoutTheOpenRouterKey(): void
    {
        $captured = [
            'url' => '',
            'headers' => [],
            'body' => '',
        ];
        $httpClient = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$captured): MockResponse {
                /** @var list<string> $headers */
                $headers = $options['headers'];
                /** @var string $body */
                $body = $options['body'];
                $captured = [
                    'url' => $url,
                    'headers' => $headers,
                    'body' => $body,
                ];

                return self::vectorResponse(array_fill(0, EmbeddingService::DIMENSIONS, 0.2));
            },
        );
        $service = new EmbeddingService(
            $httpClient,
            $this->createStub(EmbeddingBreakerInterface::class),
            $this->createStub(ModelQualityTrackerInterface::class),
            $this->createStub(LoggerInterface::class),
            new AiEndpoint(baseUrl: 'http://ollama:11434/v1', openRouterApiKey: 'sk-or-key', models: 'qwen3:8b', embeddingModel: 'own-embed'),
        );

        self::assertSame('own-embed', $service->getModel());
        self::assertNotNull($service->embed('some text'));
        self::assertSame('http://ollama:11434/v1/embeddings', $captured['url']);
        self::assertSame([], array_values(array_filter($captured['headers'], static fn (string $h): bool => str_starts_with(strtolower($h), 'authorization'))));
        self::assertStringContainsString('"model":"own-embed"', $captured['body']);
    }

    public function testAnOwnEndpointWithoutAnEmbeddingModelSendsNothing(): void
    {
        $httpClient = new MockHttpClient();
        $service = new EmbeddingService(
            $httpClient,
            $this->createStub(EmbeddingBreakerInterface::class),
            $this->createStub(ModelQualityTrackerInterface::class),
            $this->createStub(LoggerInterface::class),
            new AiEndpoint(baseUrl: 'http://ollama:11434', models: 'qwen3:8b', openRouterEmbeddingModel: 'nvidia/embed:free'),
        );

        self::assertSame('', $service->getModel());
        self::assertNull($service->embed('some text'));
        self::assertSame(0, $httpClient->getRequestsCount());
    }

    public function testEmbedReturnsNullWhenNoApiKey(): void
    {
        $httpClient = new MockHttpClient();
        $breaker = $this->createMock(EmbeddingBreakerInterface::class);
        $breaker->expects(self::never())->method('isPaused');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')
            ->with('Embedding skipped: no AI endpoint or no embedding model configured');

        $service = new EmbeddingService($httpClient, $breaker, $this->createStub(ModelQualityTrackerInterface::class), $logger, new AiEndpoint(openRouterEmbeddingModel: self::MODEL));

        self::assertNull($service->embed('some text'));
        self::assertSame(0, $httpClient->getRequestsCount());
    }

    public function testEmbedReturnsNullForEmptyText(): void
    {
        $this->assertSkipsBlankText('');
    }

    public function testEmbedReturnsNullForWhitespaceOnlyText(): void
    {
        $this->assertSkipsBlankText('   ');
    }

    public function testEmbedReturnsNullWithoutRequestWhilePaused(): void
    {
        $httpClient = new MockHttpClient();
        $breaker = $this->createStub(EmbeddingBreakerInterface::class);
        $breaker->method('isPaused')->willReturn(true);

        $tracker = $this->createMock(ModelQualityTrackerInterface::class);
        $tracker->expects(self::never())->method('recordRejection');

        self::assertNull($this->createService($httpClient, $breaker, $tracker)->embed('some text'));
        self::assertSame(0, $httpClient->getRequestsCount());
    }

    public function testEmbedFailureReturnsNullAndRecordsRejection(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{"error":"not found"}', [
            'http_code' => 404,
        ]));

        $breaker = $this->createMock(EmbeddingBreakerInterface::class);
        $breaker->method('isPaused')->willReturn(false);
        $breaker->expects(self::once())->method('recordFailure')->with(self::MODEL);
        $breaker->expects(self::never())->method('recordSuccess');

        $tracker = $this->createMock(ModelQualityTrackerInterface::class);
        $tracker->expects(self::once())->method('recordRejection')
            ->with(self::MODEL, ModelQualityCategory::Embedding);
        $tracker->expects(self::never())->method('recordAcceptance');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')
            ->with(
                'Embedding request failed for {model}: {error}',
                self::callback(static fn (array $ctx): bool => $ctx['model'] === self::MODEL && \is_string($ctx['error']) && str_contains($ctx['error'], '404')),
            );

        self::assertNull($this->createService($httpClient, $breaker, $tracker, $logger)->embed('test text'));
    }

    public function testEmbedReturnsNullOnEmptyEmbeddingResponse(): void
    {
        $this->assertRejectsResponse(self::vectorResponse([]));
    }

    public function testEmbedReturnsNullOnMissingDataKey(): void
    {
        $this->assertRejectsResponse(new MockResponse(json_encode([
            'other' => 'value',
        ], JSON_THROW_ON_ERROR)));
    }

    public function testEmbedRejectsAVectorThatDoesNotFitTheColumn(): void
    {
        $tooShort = array_fill(0, EmbeddingService::DIMENSIONS - 1, 0.1);
        $tooLong = array_fill(0, EmbeddingService::DIMENSIONS + 1, 0.1);

        foreach ([[$tooShort, 2047], [$tooLong, 2049]] as [$vector, $count]) {
            $breaker = $this->createMock(EmbeddingBreakerInterface::class);
            $breaker->method('isPaused')->willReturn(false);
            $breaker->expects(self::once())->method('recordFailure')->with(self::MODEL);
            $breaker->expects(self::never())->method('recordSuccess');
            $breaker->expects(self::once())->method('recordDimensionMismatch')->with(self::MODEL, $count);

            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects(self::once())->method('warning')
                ->with(
                    'Embedding request failed for {model}: {error}',
                    self::callback(static fn (array $ctx): bool => $ctx['error'] === \sprintf(
                        'The model returned %d dimensions, the article.embedding column stores 2048',
                        $count,
                    )),
                );

            $httpClient = new MockHttpClient(static fn (): MockResponse => self::vectorResponse($vector));

            self::assertNull($this->createService($httpClient, $breaker, logger: $logger)->embed('text'));
        }
    }

    public function testFourFailuresDoNotPause(): void
    {
        $httpClient = $this->failingClient();
        $service = $this->serviceWithRealBreaker($httpClient, new MockClock());

        for ($i = 0; $i < 5; $i++) {
            $service->embed('text');
        }

        self::assertSame(5, $httpClient->getRequestsCount());
    }

    public function testFiveFailuresPauseAndSixthCallSendsNoRequest(): void
    {
        $httpClient = $this->failingClient();
        $service = $this->serviceWithRealBreaker($httpClient, new MockClock());

        for ($i = 0; $i < 5; $i++) {
            $service->embed('text');
        }

        self::assertNull($service->embed('text'));
        self::assertSame(5, $httpClient->getRequestsCount());
    }

    public function testPauseExpiresAfterFifteenMinutes(): void
    {
        $httpClient = $this->failingClient();
        $clock = new MockClock('2026-12-01 10:00:00');
        $service = $this->serviceWithRealBreaker($httpClient, $clock);

        for ($i = 0; $i < 5; $i++) {
            $service->embed('text');
        }

        $clock->modify('+899 seconds');
        $service->embed('text');
        self::assertSame(5, $httpClient->getRequestsCount());

        $clock->modify('+1 second');
        $service->embed('text');
        self::assertSame(6, $httpClient->getRequestsCount());
    }

    public function testSuccessResetsFailureCounter(): void
    {
        $calls = 0;
        $httpClient = new MockHttpClient(static function () use (&$calls): MockResponse {
            $calls++;

            return $calls === 5 ? self::vectorResponse(array_fill(0, EmbeddingService::DIMENSIONS, 0.5)) : new MockResponse('', [
                'http_code' => 500,
            ]);
        });
        $service = $this->serviceWithRealBreaker($httpClient, new MockClock());

        // 4 failures, 1 success, 4 failures: never 5 in a row, so the 10th call still goes out
        for ($i = 0; $i < 10; $i++) {
            $service->embed('text');
        }

        self::assertSame(10, $httpClient->getRequestsCount());
    }

    private function assertSkipsBlankText(string $text): void
    {
        $httpClient = new MockHttpClient();
        $breaker = $this->createMock(EmbeddingBreakerInterface::class);
        $breaker->expects(self::never())->method('isPaused');

        $tracker = $this->createMock(ModelQualityTrackerInterface::class);
        $tracker->expects(self::never())->method('recordAcceptance');
        $tracker->expects(self::never())->method('recordRejection');

        self::assertNull($this->createService($httpClient, $breaker, $tracker)->embed($text));
        self::assertSame(0, $httpClient->getRequestsCount());
    }

    private function assertRejectsResponse(MockResponse $response): void
    {
        $breaker = $this->createMock(EmbeddingBreakerInterface::class);
        $breaker->method('isPaused')->willReturn(false);
        $breaker->expects(self::once())->method('recordFailure')->with(self::MODEL);

        $tracker = $this->createMock(ModelQualityTrackerInterface::class);
        $tracker->expects(self::once())->method('recordRejection')
            ->with(self::MODEL, ModelQualityCategory::Embedding);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')
            ->with(
                'Embedding request failed for {model}: {error}',
                self::callback(static fn (array $ctx): bool => $ctx['model'] === self::MODEL && $ctx['error'] === 'Empty embedding response'),
            );

        self::assertNull($this->createService(new MockHttpClient($response), $breaker, $tracker, $logger)->embed('test text'));
    }

    private function failingClient(): MockHttpClient
    {
        return new MockHttpClient(static fn (): MockResponse => new MockResponse('', [
            'http_code' => 404,
        ]));
    }

    private function serviceWithRealBreaker(MockHttpClient $httpClient, MockClock $clock): EmbeddingService
    {
        $breaker = new EmbeddingBreaker(new ArrayAdapter(), $clock, new NullLogger());

        return $this->createService($httpClient, $breaker);
    }

    /**
     * @param list<float> $embedding
     */
    private static function vectorResponse(array $embedding): MockResponse
    {
        return new MockResponse(json_encode([
            'data' => [[
                'embedding' => $embedding,
            ]],
        ], JSON_THROW_ON_ERROR));
    }

    private function createService(
        MockHttpClient $httpClient,
        ?EmbeddingBreakerInterface $breaker = null,
        ?ModelQualityTrackerInterface $tracker = null,
        ?LoggerInterface $logger = null,
    ): EmbeddingService {
        return new EmbeddingService(
            $httpClient,
            $breaker ?? $this->createStub(EmbeddingBreakerInterface::class),
            $tracker ?? $this->createStub(ModelQualityTrackerInterface::class),
            $logger ?? $this->createStub(LoggerInterface::class),
            new AiEndpoint(openRouterApiKey: 'test-api-key', openRouterEmbeddingModel: self::MODEL),
        );
    }
}
