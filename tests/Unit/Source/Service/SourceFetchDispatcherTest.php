<?php

declare(strict_types=1);

namespace App\Tests\Unit\Source\Service;

use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\Source\Message\FetchSourceMessage;
use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Service\SourceFetchDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(SourceFetchDispatcher::class)]
#[UsesClass(Source::class)]
#[UsesClass(Category::class)]
#[UsesClass(FetchSourceMessage::class)]
final class SourceFetchDispatcherTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $events = [];

    public function testQueuesAFetchPerSourceAfterStoringWhenItWasQueued(): void
    {
        $first = $this->source(3);
        $second = $this->source(5);

        $queued = $this->dispatcher()->dispatch([$first, $second]);

        self::assertSame(2, $queued);
        self::assertSame(['flush', 'fetch 3', 'fetch 5'], $this->events);
        self::assertSame('2026-12-02 12:00:00', $first->getFetchRequestedAt()?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-02 12:00:00', $second->getFetchRequestedAt()?->format('Y-m-d H:i:s'));
    }

    public function testSkipsASourceThatIsNotStoredYet(): void
    {
        $unsaved = $this->source(null);

        $queued = $this->dispatcher()->dispatch([$unsaved, $this->source(4)]);

        self::assertSame(1, $queued);
        self::assertSame(['flush', 'fetch 4'], $this->events);
        self::assertNull($unsaved->getFetchRequestedAt());
    }

    public function testDoesNothingWithoutSources(): void
    {
        self::assertSame(0, $this->dispatcher()->dispatch([]));
        self::assertSame([], $this->events);
    }

    private function dispatcher(): SourceFetchDispatcher
    {
        $repository = $this->createStub(SourceRepositoryInterface::class);
        $repository->method('flush')->willReturnCallback(function (): void {
            $this->events[] = 'flush';
        });

        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            self::assertInstanceOf(FetchSourceMessage::class, $message);
            $this->events[] = 'fetch ' . $message->sourceId;

            return new Envelope($message);
        });

        return new SourceFetchDispatcher($repository, $bus, new MockClock('2026-12-02 12:00:00'));
    }

    private function source(?int $id): Source
    {
        $source = new Source('Feed', sprintf('https://example.com/%d.xml', $id ?? 0), new Category('Tech', 'tech', 10, '#3B82F6'), new \DateTimeImmutable('2026-12-01'));
        if ($id !== null) {
            new \ReflectionProperty(Source::class, 'id')->setValue($source, $id);
        }

        return $source;
    }
}
