<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Platform;

use App\Shared\AI\Platform\AiEndpoint;
use App\Shared\AI\Platform\AiPlatformFactory;
use App\Shared\AI\Platform\ModelCooldownInterface;
use App\Shared\AI\Service\ModelCallRecorderInterface;
use App\Shared\Service\QueueDepthServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The own endpoint is exercised against a fake OpenAI-compatible server (MockHttpClient): no real model needed.
 */
#[CoversClass(AiPlatformFactory::class)]
final class AiPlatformFactoryTest extends TestCase
{
    /**
     * @var list<array{string, bool}>
     */
    private array $calls = [];

    /**
     * @var list<array{url: string, model: string, authorization: ?string}>
     */
    private array $requests = [];

    public function testOpenRouterUsesTheBundlePlatform(): void
    {
        $openRouter = $this->createStub(PlatformInterface::class);
        $factory = new AiPlatformFactory(new AiEndpoint(openRouterApiKey: 'sk-or-key'), $openRouter, new MockHttpClient());

        self::assertSame($openRouter, $factory->platform());
    }

    public function testTheOwnEndpointGetsTheConfiguredModelsInOrder(): void
    {
        $factory = $this->ownFactory(new AiEndpoint(
            baseUrl: 'http://llm.local:8080/v1',
            openRouterApiKey: 'sk-or-key',
            models: 'first-model,second-model',
            paidFallbackModel: 'google/gemini-2.5-flash-lite',
        ), [
            new MockResponse('{"error": {"message": "model is loading"}}', [
                'http_code' => 500,
            ]),
            $this->completion('second-model', 'Hello from the own endpoint'),
        ]);

        $result = $this->failover($factory)->invoke('openrouter/free', new MessageBag(Message::ofUser('Hi')));

        self::assertSame('Hello from the own endpoint', $result->asText());
        self::assertSame([
            [
                'url' => 'http://llm.local:8080/v1/chat/completions',
                'model' => 'first-model',
                'authorization' => null,
            ],
            [
                'url' => 'http://llm.local:8080/v1/chat/completions',
                'model' => 'second-model',
                'authorization' => null,
            ],
        ], $this->requests, 'The requested OpenRouter model, the OpenRouter key and the paid fallback stay out');
        self::assertSame([['first-model', false], ['second-model', true]], $this->calls);
    }

    public function testTheOwnEndpointGetsItsOwnKey(): void
    {
        $factory = $this->ownFactory(
            new AiEndpoint(baseUrl: 'https://llm.example.org', apiKey: 'own-key', models: 'only-model'),
            [$this->completion('only-model', 'ok')],
        );

        $this->failover($factory)->invoke('openrouter/free', new MessageBag(Message::ofUser('Hi')))->asText();

        self::assertCount(1, $this->requests);
        self::assertSame('https://llm.example.org/v1/chat/completions', $this->requests[0]['url']);
        self::assertSame('Bearer own-key', $this->requests[0]['authorization']);
    }

    public function testOnOpenRouterTheChainKeepsTheRequestedModelAndThePaidFallback(): void
    {
        $chain = ['openrouter/free', ...AiEndpoint::OPENROUTER_FALLBACK_MODELS];
        $openRouter = new ScriptedPlatform([
            ...array_fill_keys($chain, new \RuntimeException('down')),
            'paid/model' => 'paid answer',
        ]);
        $factory = new AiPlatformFactory(
            new AiEndpoint(openRouterApiKey: 'sk-or-key', paidFallbackModel: 'paid/model'),
            $openRouter,
            new MockHttpClient(),
        );

        $answer = $this->failover($factory)->invoke('openrouter/free', new MessageBag(Message::ofUser('Hi')))->asText();

        self::assertSame('paid answer', $answer);
        self::assertSame([...$chain, 'paid/model'], $openRouter->invoked());
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function ownFactory(AiEndpoint $endpoint, array $responses): AiPlatformFactory
    {
        $httpClient = new MockHttpClient(
            function (string $method, string $url, array $options) use (&$responses): MockResponse {
                /** @var string $json */
                $json = $options['body'];
                /** @var array{model: string} $body */
                $body = json_decode($json, true);
                /** @var list<string> $headers */
                $headers = $options['headers'];
                $authorization = null;
                foreach ($headers as $header) {
                    if (str_starts_with(strtolower($header), 'authorization: ')) {
                        $authorization = substr($header, \strlen('authorization: '));
                    }
                }
                $this->requests[] = [
                    'url' => $url,
                    'model' => $body['model'],
                    'authorization' => $authorization,
                ];

                return array_shift($responses) ?? new MockResponse('', [
                    'http_code' => 500,
                ]);
            },
        );

        return new AiPlatformFactory($endpoint, $this->createStub(PlatformInterface::class), $httpClient);
    }

    private function failover(AiPlatformFactory $factory): PlatformInterface
    {
        $queueDepth = $this->createStub(QueueDepthServiceInterface::class);
        $queueDepth->method('getEnrichQueueDepth')->willReturn(0);

        return $factory->failover(
            $factory->platform(),
            new NullLogger(),
            $queueDepth,
            20,
            50,
            $this->createStub(ModelCooldownInterface::class),
            $this->callRecorder(),
            new MockClock(),
        );
    }

    private function callRecorder(): ModelCallRecorderInterface
    {
        $recorder = $this->createStub(ModelCallRecorderInterface::class);
        $recorder->method('record')->willReturnCallback(function (string $model, int $durationMs, bool $succeeded): void {
            $this->calls[] = [$model, $succeeded];
        });

        return $recorder;
    }

    private function completion(string $model, string $text): MockResponse
    {
        return new MockResponse(json_encode([
            'id' => 'chatcmpl-1',
            'object' => 'chat.completion',
            'model' => $model,
            'choices' => [[
                'index' => 0,
                'message' => [
                    'role' => 'assistant',
                    'content' => $text,
                ],
                'finish_reason' => 'stop',
            ]],
        ], \JSON_THROW_ON_ERROR), [
            'response_headers' => [
                'content-type' => 'application/json',
            ],
        ]);
    }
}
