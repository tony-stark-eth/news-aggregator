<?php

declare(strict_types=1);

namespace App\Tests\Unit\Source\Scheduler;

use App\Shared\Entity\Category;
use App\Shared\Service\SettingsServiceInterface;
use App\Source\Entity\Source;
use App\Source\Message\FetchSourceMessage;
use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Scheduler\FetchScheduleProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Scheduler\Generator\MessageGenerator;

#[CoversClass(FetchScheduleProvider::class)]
final class FetchScheduleProviderTest extends TestCase
{
    public function testScheduleContainsEnabledSources(): void
    {
        $category = new Category('Tech', 'tech', 10, '#3B82F6');
        $source = new Source('Test', 'https://example.com/feed', $category, new \DateTimeImmutable());

        // We need to set the ID via reflection since it's auto-generated
        $ref = new \ReflectionProperty(Source::class, 'id');
        $ref->setValue($source, 1);

        $repo = $this->createStub(SourceRepositoryInterface::class);
        $repo->method('findEnabled')->willReturn([$source]);

        $provider = new FetchScheduleProvider($repo, $this->createSettingsService(15), new ArrayAdapter());
        $schedule = $provider->getSchedule();

        $messages = $schedule->getRecurringMessages();
        self::assertCount(1, $messages);
    }

    public function testScheduleKeepsItsStateAcrossWorkerRestarts(): void
    {
        $repo = $this->createStub(SourceRepositoryInterface::class);
        $repo->method('findEnabled')->willReturn([]);
        $stateCache = new ArrayAdapter();

        $schedule = new FetchScheduleProvider($repo, $this->createSettingsService(15), $stateCache)->getSchedule();

        self::assertSame($stateCache, $schedule->getState());
        self::assertTrue($schedule->shouldProcessOnlyLastMissedRun());
    }

    /**
     * The workers stop after an hour and start again. A schedule that only counts from the
     * start of its process never reaches a source with an hourly interval (#250).
     */
    public function testHourlySourceComesDueAlthoughTheWorkerRestartsEveryHour(): void
    {
        $category = new Category('Tech', 'tech', 10, '#3B82F6');
        $source = new Source('Test', 'https://example.com/feed', $category, new \DateTimeImmutable());
        new \ReflectionProperty(Source::class, 'id')->setValue($source, 7);

        $repo = $this->createStub(SourceRepositoryInterface::class);
        $repo->method('findEnabled')->willReturn([$source]);

        $clock = new MockClock('2026-04-04 12:00:00');
        $stateCache = new ArrayAdapter();
        $fetches = [];

        // A restart every 50 minutes, so no single process lives for a whole interval
        for ($run = 0; $run < 6; ++$run) {
            $provider = new FetchScheduleProvider($repo, $this->createSettingsService(60), $stateCache);
            $generator = new MessageGenerator($provider, 'fetch', $clock);
            foreach ($generator->getMessages() as $message) {
                if ($message instanceof FetchSourceMessage) {
                    $fetches[] = sprintf('%s source %d', $clock->now()->format('H:i'), $message->sourceId);
                }
            }

            $clock->sleep(3000);
        }

        // Due at 13:00, 14:00, 15:00 and 16:00; each is picked up by the first process running after it
        self::assertSame(['13:40 source 7', '14:30 source 7', '15:20 source 7', '16:10 source 7'], $fetches);
    }

    public function testScheduleUsesPerSourceIntervalWhenSet(): void
    {
        $category = new Category('Tech', 'tech', 10, '#3B82F6');
        $source = new Source('Test', 'https://example.com/feed', $category, new \DateTimeImmutable());
        $source->setFetchIntervalMinutes(45);

        $ref = new \ReflectionProperty(Source::class, 'id');
        $ref->setValue($source, 1);

        $repo = $this->createStub(SourceRepositoryInterface::class);
        $repo->method('findEnabled')->willReturn([$source]);

        $provider = new FetchScheduleProvider($repo, $this->createSettingsService(15), new ArrayAdapter());
        $schedule = $provider->getSchedule();

        $messages = $schedule->getRecurringMessages();
        self::assertCount(1, $messages);
    }

    public function testScheduleFallsToCategoryIntervalWhenSourceHasNone(): void
    {
        $category = new Category('Tech', 'tech', 10, '#3B82F6');
        // Category has fetchIntervalMinutes set via reflection
        $catRef = new \ReflectionProperty(Category::class, 'fetchIntervalMinutes');
        $catRef->setValue($category, 30);

        $source = new Source('Test', 'https://example.com/feed', $category, new \DateTimeImmutable());
        // source fetchIntervalMinutes is null by default

        $ref = new \ReflectionProperty(Source::class, 'id');
        $ref->setValue($source, 1);

        $repo = $this->createStub(SourceRepositoryInterface::class);
        $repo->method('findEnabled')->willReturn([$source]);

        $provider = new FetchScheduleProvider($repo, $this->createSettingsService(60), new ArrayAdapter());
        $schedule = $provider->getSchedule();

        $messages = $schedule->getRecurringMessages();
        self::assertCount(1, $messages);
    }

    public function testScheduleUsesDefaultWhenSourceAndCategoryHaveNoInterval(): void
    {
        $category = new Category('Tech', 'tech', 10, '#3B82F6');
        $source = new Source('Test', 'https://example.com/feed', $category, new \DateTimeImmutable());

        $ref = new \ReflectionProperty(Source::class, 'id');
        $ref->setValue($source, 1);

        $repo = $this->createStub(SourceRepositoryInterface::class);
        $repo->method('findEnabled')->willReturn([$source]);

        $provider = new FetchScheduleProvider($repo, $this->createSettingsService(60), new ArrayAdapter());
        $schedule = $provider->getSchedule();

        $messages = $schedule->getRecurringMessages();
        self::assertCount(1, $messages);
    }

    public function testSourceIntervalTakesPrecedenceOverCategoryInterval(): void
    {
        $category = new Category('Tech', 'tech', 10, '#3B82F6');
        $catRef = new \ReflectionProperty(Category::class, 'fetchIntervalMinutes');
        $catRef->setValue($category, 30);

        $source = new Source('Test', 'https://example.com/feed', $category, new \DateTimeImmutable());
        $source->setFetchIntervalMinutes(10);

        $ref = new \ReflectionProperty(Source::class, 'id');
        $ref->setValue($source, 1);

        $repo = $this->createStub(SourceRepositoryInterface::class);
        $repo->method('findEnabled')->willReturn([$source]);

        $provider = new FetchScheduleProvider($repo, $this->createSettingsService(60), new ArrayAdapter());
        $schedule = $provider->getSchedule();

        $messages = $schedule->getRecurringMessages();
        self::assertCount(1, $messages);
    }

    public function testEmptyScheduleWhenNoSources(): void
    {
        $repo = $this->createStub(SourceRepositoryInterface::class);
        $repo->method('findEnabled')->willReturn([]);

        $provider = new FetchScheduleProvider($repo, $this->createSettingsService(15), new ArrayAdapter());
        $schedule = $provider->getSchedule();

        $messages = $schedule->getRecurringMessages();
        self::assertCount(0, $messages);
    }

    private function createSettingsService(int $defaultInterval): SettingsServiceInterface
    {
        $settings = $this->createStub(SettingsServiceInterface::class);
        $settings->method('getFetchDefaultInterval')->willReturn($defaultInterval);

        return $settings;
    }
}
