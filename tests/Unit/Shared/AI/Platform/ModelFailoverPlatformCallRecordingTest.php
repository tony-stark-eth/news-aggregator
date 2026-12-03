<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Platform;

use App\Shared\AI\Platform\ModelFailoverPlatform;
use App\Shared\AI\Service\ModelCallRecorderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Bridge\Generic\Factory as GenericFactory;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Call recording against a real OpenAI-compatible platform: the answer names the model that actually answered.
 */
#[CoversClass(ModelFailoverPlatform::class)]
final class ModelFailoverPlatformCallRecordingTest extends TestCase
{
    /**
     * @var list<array{string, int, bool}>
     */
    private array $calls = [];

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function answeringModels(): iterable
    {
        yield 'resolved model' => ['vendor/resolved-model:free', 'vendor/resolved-model:free'];
        yield 'empty name' => ['', 'openrouter/free'];
        yield 'not a string' => [42, 'openrouter/free'];
        yield 'missing' => [null, 'openrouter/free'];
    }

    #[DataProvider('answeringModels')]
    public function testTheAnsweringModelIsRecorded(mixed $answeringModel, string $recorded): void
    {
        $platform = $this->platform([$this->completion($answeringModel, 'answer')]);

        self::assertSame('answer', $platform->invoke('openrouter/free', $this->prompt())->asText());
        self::assertSame([[$recorded, 0, true]], $this->calls);
    }

    public function testAnErrorResponseIsAFailedCallAndTheNextModelAnswers(): void
    {
        $platform = $this->platform([
            new MockResponse('{"error": {"message": "model is loading"}}', [
                'http_code' => 500,
            ]),
            $this->completion('second/model', 'second answer'),
        ], ['second/model']);

        self::assertSame('second answer', $platform->invoke('first/model', $this->prompt())->asText());
        self::assertSame([['first/model', 0, false], ['second/model', 0, true]], $this->calls);
    }

    public function testTheDurationCountsMilliseconds(): void
    {
        $clock = new MockClock('2026-12-03 10:00:00.250000');
        $httpClient = new MockHttpClient(function () use ($clock): MockResponse {
            $clock->sleep(1.2345);

            return $this->completion('a/model', 'answer');
        });

        $this->platform($httpClient, clock: $clock)->invoke('a/model', $this->prompt())->asText();

        self::assertSame([['a/model', 1234, true]], $this->calls);
    }

    /**
     * @param list<MockResponse>|MockHttpClient $responses
     * @param list<string> $fallbackModels
     */
    private function platform(array|MockHttpClient $responses, array $fallbackModels = [], ?MockClock $clock = null): ModelFailoverPlatform
    {
        $recorder = $this->createStub(ModelCallRecorderInterface::class);
        $recorder->method('record')->willReturnCallback(function (string $model, int $durationMs, bool $succeeded): void {
            $this->calls[] = [$model, $durationMs, $succeeded];
        });
        $httpClient = $responses instanceof MockHttpClient ? $responses : new MockHttpClient($responses);

        return new ModelFailoverPlatform(
            GenericFactory::createPlatform('http://llm.local', null, $httpClient),
            $fallbackModels,
            callRecorder: $recorder,
            clock: $clock ?? new MockClock(),
        );
    }

    private function prompt(): MessageBag
    {
        return new MessageBag(Message::ofUser('Hi'));
    }

    private function completion(mixed $model, string $text): MockResponse
    {
        $body = [
            'id' => 'chatcmpl-1',
            'object' => 'chat.completion',
            'choices' => [[
                'index' => 0,
                'message' => [
                    'role' => 'assistant',
                    'content' => $text,
                ],
                'finish_reason' => 'stop',
            ]],
        ];
        if ($model !== null) {
            $body['model'] = $model;
        }

        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), [
            'response_headers' => [
                'content-type' => 'application/json',
            ],
        ]);
    }
}
