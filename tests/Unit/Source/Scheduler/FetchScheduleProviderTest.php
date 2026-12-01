<?php

declare(strict_types=1);

namespace App\Tests\Unit\Source\Scheduler;

use App\Source\Message\DispatchDueSourcesMessage;
use App\Source\Scheduler\FetchScheduleProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Scheduler\Generator\MessageGenerator;

#[CoversClass(FetchScheduleProvider::class)]
final class FetchScheduleProviderTest extends TestCase
{
    public function testOneMessageThatQueuesTheDueSources(): void
    {
        $messages = new FetchScheduleProvider(new ArrayAdapter())->getSchedule()->getRecurringMessages();

        self::assertCount(1, $messages);
    }

    public function testScheduleKeepsItsStateAcrossWorkerRestarts(): void
    {
        $stateCache = new ArrayAdapter();

        $schedule = new FetchScheduleProvider($stateCache)->getSchedule();

        self::assertSame($stateCache, $schedule->getState());
        self::assertTrue($schedule->shouldProcessOnlyLastMissedRun());
    }

    /**
     * The due sources are looked up every minute, also right after a worker restart, and a
     * worker that was down for a while catches up with one run, not one per missed minute.
     */
    public function testRunsEveryMinuteAcrossWorkerRestarts(): void
    {
        $clock = new MockClock('2026-12-02 12:00:00');
        $stateCache = new ArrayAdapter();
        $runs = [];

        foreach ([60, 60, 60, 300, 60] as $pause) {
            // A new worker process, as after a restart
            $generator = new MessageGenerator(new FetchScheduleProvider($stateCache), 'fetch', $clock);
            foreach ($generator->getMessages() as $message) {
                self::assertInstanceOf(DispatchDueSourcesMessage::class, $message);
                $runs[] = $clock->now()->format('H:i');
            }

            $clock->sleep($pause);
        }

        self::assertSame(['12:01', '12:02', '12:03', '12:08'], $runs);
    }
}
