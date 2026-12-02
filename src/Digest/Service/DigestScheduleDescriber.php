<?php

declare(strict_types=1);

namespace App\Digest\Service;

use App\Digest\ValueObject\DigestSchedule;
use Cron\CronExpression;
use Psr\Clock\ClockInterface;

/**
 * Turns the common cron patterns of a digest into a sentence ("Weekdays at 07:00") and lists the next runs.
 * Patterns it does not know keep a null description; the next runs still show what they mean.
 */
final readonly class DigestScheduleDescriber implements DigestScheduleDescriberInterface
{
    public const int NEXT_RUNS = 3;

    private const array DAY_NAMES = [
        '0' => 'Sunday',
        '1' => 'Monday',
        '2' => 'Tuesday',
        '3' => 'Wednesday',
        '4' => 'Thursday',
        '5' => 'Friday',
        '6' => 'Saturday',
        '7' => 'Sunday',
    ];

    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function describe(string $expression): DigestSchedule
    {
        $expression = trim($expression);
        if ($expression === '' || ! CronExpression::isValidExpression($expression)) {
            return new DigestSchedule($expression, false, null, []);
        }

        $cron = new CronExpression($expression);
        $nextRuns = [];
        foreach ($cron->getMultipleRunDates(self::NEXT_RUNS, $this->clock->now()) as $run) {
            $nextRuns[] = \DateTimeImmutable::createFromInterface($run);
        }

        $parts = preg_split('/\s+/', $cron->getExpression() ?? '');

        return new DigestSchedule($expression, true, \is_array($parts) ? $this->sentence($parts) : null, $nextRuns);
    }

    /**
     * @param list<string> $parts minute, hour, day of month, month, day of week
     */
    private function sentence(array $parts): ?string
    {
        if (\count($parts) !== 5 || $parts[3] !== '*') {
            return null;
        }

        [$minute, $hour, $dayOfMonth, , $dayOfWeek] = $parts;

        if (ctype_digit($minute) && ctype_digit($hour)) {
            return $this->atTime($dayOfMonth, $dayOfWeek, sprintf('%02d:%02d', (int) $hour, (int) $minute));
        }

        if ($dayOfMonth !== '*' || $dayOfWeek !== '*') {
            return null;
        }

        return $this->repeating($minute, $hour);
    }

    /**
     * Schedules that run several times a day, every day.
     */
    private function repeating(string $minute, string $hour): ?string
    {
        if (ctype_digit($minute) && $hour === '*') {
            return (int) $minute === 0 ? 'Every hour, on the hour' : sprintf('Every hour at minute %d', (int) $minute);
        }

        if (ctype_digit($minute) && preg_match('#^\*/(\d+)$#', $hour, $match) === 1) {
            return sprintf('Every %d hours at minute %d', (int) $match[1], (int) $minute);
        }

        if ($hour === '*' && preg_match('#^\*/(\d+)$#', $minute, $match) === 1) {
            return sprintf('Every %d minutes', (int) $match[1]);
        }

        return null;
    }

    private function atTime(string $dayOfMonth, string $dayOfWeek, string $time): ?string
    {
        if ($dayOfMonth === '*') {
            $days = $this->days($dayOfWeek);

            return $days === null ? null : sprintf('%s at %s', $days, $time);
        }

        if (ctype_digit($dayOfMonth) && $dayOfWeek === '*') {
            return sprintf('Monthly on day %d at %s', (int) $dayOfMonth, $time);
        }

        return null;
    }

    private function days(string $dayOfWeek): ?string
    {
        if ($dayOfWeek === '*') {
            return 'Every day';
        }

        if ($dayOfWeek === '1-5') {
            return 'Weekdays';
        }

        if (\in_array($dayOfWeek, ['0,6', '6,0', '6,7', '6-7'], true)) {
            return 'Weekends';
        }

        $names = [];
        foreach (explode(',', $dayOfWeek) as $day) {
            if (! isset(self::DAY_NAMES[$day])) {
                return null;
            }

            $names[] = self::DAY_NAMES[$day];
        }

        $last = array_pop($names);

        return 'Every ' . ($names === [] ? $last : implode(', ', $names) . ' and ' . $last);
    }
}
