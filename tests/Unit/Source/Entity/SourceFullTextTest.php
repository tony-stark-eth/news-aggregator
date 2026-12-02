<?php

declare(strict_types=1);

namespace App\Tests\Unit\Source\Entity;

use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Source::class)]
final class SourceFullTextTest extends TestCase
{
    private const string NOW = '2026-12-02 14:00:00';

    public function testANewSourceFetchesFullText(): void
    {
        $source = $this->createSource();

        self::assertTrue($source->isFullTextEnabled());
        self::assertSame(0, $source->getFullTextFailureStreak());
        self::assertNull($source->getFullTextDisabledAt());
    }

    public function testFailuresBelowTheLimitKeepFullTextOn(): void
    {
        $source = $this->createSource();

        $switchedOff = $this->failTimes($source, Source::FULL_TEXT_FAILURE_LIMIT - 1);

        self::assertSame([false], array_unique($switchedOff));
        self::assertTrue($source->isFullTextEnabled());
        self::assertSame(Source::FULL_TEXT_FAILURE_LIMIT - 1, $source->getFullTextFailureStreak());
        self::assertNull($source->getFullTextDisabledAt());
    }

    public function testTheFailureAtTheLimitSwitchesFullTextOff(): void
    {
        $source = $this->createSource();
        $this->failTimes($source, Source::FULL_TEXT_FAILURE_LIMIT - 1);

        self::assertTrue($source->recordFullTextFailure(new \DateTimeImmutable(self::NOW)));

        self::assertFalse($source->isFullTextEnabled());
        self::assertSame(Source::FULL_TEXT_FAILURE_LIMIT, $source->getFullTextFailureStreak());
        self::assertSame(self::NOW, $source->getFullTextDisabledAt()?->format('Y-m-d H:i:s'));
    }

    public function testFailuresAfterTheSwitchOffChangeNothing(): void
    {
        $source = $this->createSource();
        $this->failTimes($source, Source::FULL_TEXT_FAILURE_LIMIT);

        self::assertFalse($source->recordFullTextFailure(new \DateTimeImmutable('2026-12-03 09:00:00')));

        self::assertSame(Source::FULL_TEXT_FAILURE_LIMIT, $source->getFullTextFailureStreak());
        self::assertSame(self::NOW, $source->getFullTextDisabledAt()?->format('Y-m-d H:i:s'));
    }

    public function testASuccessEndsTheStreak(): void
    {
        $source = $this->createSource();
        $this->failTimes($source, Source::FULL_TEXT_FAILURE_LIMIT - 1);

        $source->recordFullTextSuccess();
        $this->failTimes($source, Source::FULL_TEXT_FAILURE_LIMIT - 1);

        self::assertTrue($source->isFullTextEnabled());
        self::assertSame(Source::FULL_TEXT_FAILURE_LIMIT - 1, $source->getFullTextFailureStreak());
    }

    public function testSwitchingFullTextOnAgainStartsANewStreak(): void
    {
        $source = $this->createSource();
        $this->failTimes($source, Source::FULL_TEXT_FAILURE_LIMIT);

        $source->setFullTextEnabled(true);

        self::assertTrue($source->isFullTextEnabled());
        self::assertSame(0, $source->getFullTextFailureStreak());
        self::assertNull($source->getFullTextDisabledAt());
    }

    public function testSavingTheFormWithFullTextStillOnKeepsTheStreak(): void
    {
        $source = $this->createSource();
        $this->failTimes($source, 3);

        $source->setFullTextEnabled(true);

        self::assertSame(3, $source->getFullTextFailureStreak());
    }

    public function testSwitchingFullTextOffByHandIsNoAutomaticSwitchOff(): void
    {
        $source = $this->createSource();

        $source->setFullTextEnabled(false);

        self::assertFalse($source->isFullTextEnabled());
        self::assertNull($source->getFullTextDisabledAt());
        self::assertFalse($source->recordFullTextFailure(new \DateTimeImmutable(self::NOW)));
        self::assertSame(0, $source->getFullTextFailureStreak());
    }

    /**
     * @return list<bool> whether each failure switched full text off
     */
    private function failTimes(Source $source, int $times): array
    {
        $switchedOff = [];
        for ($i = 0; $i < $times; ++$i) {
            $switchedOff[] = $source->recordFullTextFailure(new \DateTimeImmutable(self::NOW));
        }

        return $switchedOff;
    }

    private function createSource(): Source
    {
        return new Source(
            'Le Monde',
            'https://www.lemonde.fr/rss/une.xml',
            new Category('World', 'world', 10, '#3B82F6'),
            new \DateTimeImmutable('2026-12-01 09:00:00'),
        );
    }
}
