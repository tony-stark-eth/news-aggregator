<?php

declare(strict_types=1);

namespace App\Tests\Unit\Source\MessageHandler;

use App\Shared\Entity\Category;
use App\Shared\Service\SettingsServiceInterface;
use App\Source\Entity\Source;
use App\Source\Message\DispatchDueSourcesMessage;
use App\Source\MessageHandler\DispatchDueSourcesHandler;
use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Service\SourceFetchDispatcherInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DispatchDueSourcesHandler::class)]
#[UsesClass(Source::class)]
#[UsesClass(Category::class)]
final class DispatchDueSourcesHandlerTest extends TestCase
{
    private const string NOW = '2026-12-02 12:00:00';

    /**
     * @var list<Source>
     */
    private array $queued = [];

    public function testQueuesOnlyTheDueSources(): void
    {
        $new = $this->source('new');
        $due = $this->source('due');
        $due->recordSuccess(new \DateTimeImmutable('2026-12-02 11:00:00'));
        $recent = $this->source('recent');
        $recent->recordSuccess(new \DateTimeImmutable('2026-12-02 11:30:00'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with('Queued fetches of {count} due sources', [
            'count' => 2,
        ]);

        $this->handler([$new, $due, $recent], 60, $logger)(new DispatchDueSourcesMessage());

        self::assertSame([$new, $due], $this->queued);
    }

    public function testUsesTheCurrentDefaultInterval(): void
    {
        $source = $this->source('feed');
        $source->recordSuccess(new \DateTimeImmutable('2026-12-02 11:30:00'));

        $this->handler([$source], 30, $this->createStub(LoggerInterface::class))(new DispatchDueSourcesMessage());

        self::assertSame([$source], $this->queued);
    }

    public function testLogsNothingWhenNothingIsDue(): void
    {
        $source = $this->source('feed');
        $source->recordSuccess(new \DateTimeImmutable('2026-12-02 11:59:00'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('info');

        $this->handler([$source], 60, $logger)(new DispatchDueSourcesMessage());

        self::assertSame([], $this->queued);
    }

    /**
     * @param list<Source> $sources
     */
    private function handler(array $sources, int $defaultInterval, LoggerInterface $logger): DispatchDueSourcesHandler
    {
        $repository = $this->createStub(SourceRepositoryInterface::class);
        $repository->method('findEnabled')->willReturn($sources);

        $settings = $this->createStub(SettingsServiceInterface::class);
        $settings->method('getFetchDefaultInterval')->willReturn($defaultInterval);

        $dispatcher = $this->createStub(SourceFetchDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(function (iterable $sources): int {
            foreach ($sources as $source) {
                self::assertInstanceOf(Source::class, $source);
                $this->queued[] = $source;
            }

            return \count($this->queued);
        });

        return new DispatchDueSourcesHandler($repository, $settings, $dispatcher, new MockClock(self::NOW), $logger);
    }

    private function source(string $name): Source
    {
        return new Source($name, sprintf('https://example.com/%s.xml', $name), new Category('Tech', 'tech', 10, '#3B82F6'), new \DateTimeImmutable('2026-12-01'));
    }
}
