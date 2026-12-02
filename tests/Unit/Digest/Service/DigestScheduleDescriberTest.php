<?php

declare(strict_types=1);

namespace App\Tests\Unit\Digest\Service;

use App\Digest\Service\DigestScheduleDescriber;
use App\Digest\ValueObject\DigestSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DigestScheduleDescriber::class)]
#[CoversClass(DigestSchedule::class)]
final class DigestScheduleDescriberTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function provideExpressions(): iterable
    {
        yield 'every day' => ['0 8 * * *', 'Every day at 08:00'];
        yield 'minutes and hours are padded' => ['5 7 * * *', 'Every day at 07:05'];
        yield 'macro' => ['@daily', 'Every day at 00:00'];
        yield 'weekdays' => ['0 7 * * 1-5', 'Weekdays at 07:00'];
        yield 'weekends' => ['30 9 * * 6,0', 'Weekends at 09:30'];
        yield 'weekends as range' => ['30 9 * * 6-7', 'Weekends at 09:30'];
        yield 'one day' => ['0 9 * * 1', 'Every Monday at 09:00'];
        yield 'sunday as seven' => ['0 9 * * 7', 'Every Sunday at 09:00'];
        yield 'two days' => ['0 18 * * 2,4', 'Every Tuesday and Thursday at 18:00'];
        yield 'three days' => ['0 6 * * 1,3,5', 'Every Monday, Wednesday and Friday at 06:00'];
        yield 'monthly' => ['0 8 1 * *', 'Monthly on day 1 at 08:00'];
        yield 'hourly on the hour' => ['0 * * * *', 'Every hour, on the hour'];
        yield 'hourly at a minute' => ['15 * * * *', 'Every hour at minute 15'];
        yield 'every few hours' => ['0 */6 * * *', 'Every 6 hours at minute 0'];
        yield 'every few minutes' => ['*/30 * * * *', 'Every 30 minutes'];
        yield 'named day stays custom' => ['0 9 * * MON', null];
        yield 'one month only' => ['0 9 * 1 *', null];
        yield 'day of month and weekday' => ['0 9 1 * 1', null];
        yield 'hour range' => ['0 9-17 * * *', null];
        yield 'minute list' => ['0,30 * * * *', null];
        yield 'every few hours on weekdays' => ['0 */6 * * 1-5', null];
        yield 'every few minutes in one hour' => ['*/5 9 * * *', null];
    }

    #[DataProvider('provideExpressions')]
    public function testDescribesCommonPatterns(string $expression, ?string $description): void
    {
        $schedule = $this->describer()->describe($expression);

        self::assertTrue($schedule->valid);
        self::assertSame($description, $schedule->description);
    }

    public function testListsTheNextThreeRuns(): void
    {
        $schedule = $this->describer()->describe('  0 9 * * 1  ');

        self::assertSame('0 9 * * 1', $schedule->expression);
        self::assertSame(
            ['2026-12-07 09:00', '2026-12-14 09:00', '2026-12-21 09:00'],
            array_map(static fn (\DateTimeImmutable $run): string => $run->format('Y-m-d H:i'), $schedule->nextRuns),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidExpressions(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'words' => ['every morning'];
        yield 'minute out of range' => ['61 8 * * *'];
        yield 'four fields' => ['0 8 * *'];
    }

    #[DataProvider('provideInvalidExpressions')]
    public function testRejectsInvalidExpressions(string $expression): void
    {
        $schedule = $this->describer()->describe($expression);

        self::assertFalse($schedule->valid);
        self::assertNull($schedule->description);
        self::assertSame([], $schedule->nextRuns);
    }

    private function describer(): DigestScheduleDescriber
    {
        // A Wednesday
        return new DigestScheduleDescriber(new MockClock('2026-12-02 10:00:00'));
    }
}
