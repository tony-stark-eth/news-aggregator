<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\CoverageMember;
use App\Article\Cluster\RuleBasedCoverageComparison;
use App\Article\Cluster\SentimentSpread;
use App\Article\Cluster\StoryCoverage;
use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Shared\Entity\Category;
use App\Shared\Service\SettingsServiceInterface;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleBasedCoverageComparison::class)]
#[UsesClass(CoverageMember::class)]
#[UsesClass(StoryCoverage::class)]
#[UsesClass(SentimentSpread::class)]
final class RuleBasedCoverageComparisonTest extends TestCase
{
    private const string START = '2026-12-03 10:00:00+00:00';

    private Category $category;

    protected function setUp(): void
    {
        $this->category = new Category('World', 'world', 10, '#3B82F6');
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function offsetProvider(): iterable
    {
        yield 'the first report' => [0, 7200, 'first'];
        yield 'at the same time' => [1, 59, '+0 min'];
        yield 'one minute' => [1, 60, '+1 min'];
        yield 'just under an hour' => [1, 3599, '+59 min'];
        yield 'an hour' => [1, 3600, '+1 h'];
        yield 'just under two days' => [2, 48 * 3600 - 1, '+47 h'];
        yield 'two days' => [2, 48 * 3600, '+2 d'];
        yield 'three and a half days' => [3, 84 * 3600, '+3 d'];
    }

    #[DataProvider('offsetProvider')]
    public function testOffsetNamesTheTimeSinceTheFirstReport(int $index, int $seconds, string $expected): void
    {
        self::assertSame($expected, RuleBasedCoverageComparison::offset($index, $seconds));
    }

    public function testMembersFollowTheTimeTheyWereReported(): void
    {
        $source = $this->source('Tagesschau');
        $late = $this->article(1, $source, 'Late', published: '+3 hours 5 minutes');
        $unpublished = $this->article(2, $source, 'Fetched only', fetched: '+40 minutes');
        $first = $this->article(3, $source, 'First', published: '+0 minutes', fetched: '+2 hours');

        $coverage = $this->compare([$late, $unpublished, $first]);

        self::assertSame([$first, $unpublished, $late], array_map(static fn (CoverageMember $member): Article => $member->article, $coverage->members));
        self::assertSame(['first', '+40 min', '+3 h'], array_map(static fn (CoverageMember $member): string => $member->offset, $coverage->members));
        self::assertSame($first, $coverage->lead()?->article);
        self::assertEquals(new \DateTimeImmutable(self::START), $coverage->firstSeenAt);
        self::assertEquals(new \DateTimeImmutable(self::START)->modify('+3 hours 5 minutes'), $coverage->lastSeenAt);
        self::assertEquals(new \DateTimeImmutable(self::START)->modify('+40 minutes'), $coverage->members[1]->seenAt);
    }

    public function testMembersReportedAtTheSameTimeFollowTheirId(): void
    {
        $source = $this->source('Reuters');
        $later = $this->article(9, $source, 'Nine');
        $earlier = $this->article(4, $source, 'Four');

        $coverage = $this->compare([$later, $earlier]);

        self::assertSame([$earlier, $later], array_map(static fn (CoverageMember $member): Article => $member->article, $coverage->members));
        self::assertSame('+0 min', $coverage->members[1]->offset);
    }

    public function testAStoryWithoutVisibleMembersKeepsItsOwnTimes(): void
    {
        $story = new StoryCluster(new \DateTimeImmutable('2026-12-01 08:00'), new \DateTimeImmutable('2026-12-02 09:30'));

        $coverage = new RuleBasedCoverageComparison($this->settings('en'))->compare($story, []);

        self::assertSame([], $coverage->members);
        self::assertNull($coverage->lead());
        self::assertSame(0, $coverage->sourceCount);
        self::assertNull($coverage->sentiment);
        self::assertEquals(new \DateTimeImmutable('2026-12-01 08:00'), $coverage->firstSeenAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-02 09:30'), $coverage->lastSeenAt);
    }

    public function testCountsSourcesAndSpreadsTheTone(): void
    {
        $tagesschau = $this->source('Tagesschau');
        $bbc = $this->source('BBC');
        $members = [
            $this->article(1, $tagesschau, 'A', sentiment: -0.6),
            $this->article(2, $bbc, 'B', sentiment: 0.2),
            $this->article(3, $bbc, 'C'),
            $this->article(4, $tagesschau, 'D', sentiment: 0.7),
        ];

        $coverage = $this->compare($members);

        self::assertSame(2, $coverage->sourceCount);
        self::assertInstanceOf(SentimentSpread::class, $coverage->sentiment);
        self::assertSame(-0.6, $coverage->sentiment->min);
        self::assertSame(0.7, $coverage->sentiment->max);
        self::assertEqualsWithDelta(0.1, $coverage->sentiment->mean, 0.0001);
    }

    public function testWithoutAnyToneThereIsNoSpread(): void
    {
        $coverage = $this->compare([$this->article(1, $this->source('BBC'), 'A')]);

        self::assertNull($coverage->sentiment);
    }

    public function testATranslatedHeadlineKeepsTheOriginal(): void
    {
        $source = $this->source('Tagesschau');
        $translated = $this->article(1, $source, 'Election in Berlin');
        $translated->setTitleOriginal('Wahl in Berlin');
        $untranslated = $this->article(2, $source, 'Vote count in Berlin');
        $sameLanguage = $this->article(3, $source, 'Berlin votes');
        $sameLanguage->setTitleOriginal('Berlin votes');

        $members = $this->compare([$translated, $untranslated, $sameLanguage])->members;

        self::assertSame('Election in Berlin', $members[0]->headline);
        self::assertSame('Wahl in Berlin', $members[0]->originalHeadline);
        self::assertNull($members[1]->originalHeadline);
        self::assertSame('Berlin votes', $members[2]->headline);
        self::assertNull($members[2]->originalHeadline);
    }

    public function testAnEqualFingerprintNamesTheEarliestSourceWithThatText(): void
    {
        $wire = $this->article(1, $this->source('dpa'), 'Wire', fingerprint: 'abc');
        $copy = $this->article(2, $this->source('Spiegel'), 'Copy', fingerprint: 'abc');
        $secondCopy = $this->article(3, $this->source('Zeit'), 'Copy again', fingerprint: 'abc');
        $own = $this->article(4, $this->source('FAZ'), 'Own text', fingerprint: 'def');
        $none = $this->article(5, $this->source('taz'), 'No fingerprint');
        $empty = $this->article(6, $this->source('SZ'), 'Empty fingerprint', fingerprint: '');
        $alsoEmpty = $this->article(7, $this->source('WELT'), 'Empty again', fingerprint: '');

        $members = $this->compare([$wire, $copy, $secondCopy, $own, $none, $empty, $alsoEmpty])->members;

        self::assertSame([null, 'dpa', 'dpa', null, null, null, null], array_map(static fn (CoverageMember $member): ?string => $member->sameTextAs, $members));
    }

    public function testStressesAreTheKeywordsNoOtherMemberHas(): void
    {
        $a = $this->article(1, $this->source('A'), 'A', keywords: ['Berlin', 'Wahl', ' SPD ', 'Über', '2026']);
        $b = $this->article(2, $this->source('B'), 'B', keywords: [' berlin', 'CDU', 'über', '2026', '']);
        $c = $this->article(3, $this->source('C'), 'C', keywords: []);
        $d = $this->article(4, $this->source('D'), 'D');

        $members = $this->compare([$a, $b, $c, $d])->members;

        self::assertSame(['Wahl', 'SPD'], $members[0]->stresses);
        self::assertSame(['CDU'], $members[1]->stresses);
        self::assertSame([], $members[2]->stresses);
        self::assertSame([], $members[3]->stresses);
    }

    public function testTheFirstSpellingOfAKeywordIsKept(): void
    {
        $a = $this->article(1, $this->source('A'), 'A', keywords: ['SPD', 'spd']);
        $b = $this->article(2, $this->source('B'), 'B', keywords: ['CDU']);

        self::assertSame(['SPD'], $this->compare([$a, $b])->members[0]->stresses);
    }

    public function testAMemberAloneWithKeywordsStressesNothing(): void
    {
        $a = $this->article(1, $this->source('A'), 'A', keywords: ['Berlin']);
        $b = $this->article(2, $this->source('B'), 'B');

        self::assertSame([], $this->compare([$a, $b])->members[0]->stresses);
    }

    public function testKeywordsAreComparedInTheFirstDisplayLanguage(): void
    {
        $german = $this->article(1, $this->source('Tagesschau'), 'Election', keywords: ['Wahl', 'Kanzler']);
        $german->setTranslations([
            'de' => [
                'title' => 'Wahl',
                'summary' => null,
                'keywords' => ['Wahl', 'Kanzler'],
            ],
            'en' => [
                'title' => 'Election',
                'summary' => null,
                'keywords' => ['election', 'chancellor'],
            ],
        ]);
        $english = $this->article(2, $this->source('BBC'), 'Election day', keywords: ['Election', 'Turnout']);

        $members = $this->compare([$german, $english], ' en , de')->members;

        self::assertSame(['chancellor'], $members[0]->stresses);
        self::assertSame(['Turnout'], $members[1]->stresses);
    }

    /**
     * @param list<Article> $members
     */
    private function compare(array $members, string $languages = 'en'): StoryCoverage
    {
        $story = new StoryCluster(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-02'));

        return new RuleBasedCoverageComparison($this->settings($languages))->compare($story, $members);
    }

    private function settings(string $languages): SettingsServiceInterface
    {
        $settings = self::createStub(SettingsServiceInterface::class);
        $settings->method('getDisplayLanguages')->willReturn($languages);

        return $settings;
    }

    private function source(string $name): Source
    {
        return new Source($name, 'https://example.com/' . $name . '.xml', $this->category, new \DateTimeImmutable(self::START));
    }

    /**
     * @param list<string>|null $keywords
     */
    private function article(
        int $id,
        Source $source,
        string $title,
        ?string $published = null,
        string $fetched = '+0 minutes',
        ?float $sentiment = null,
        ?string $fingerprint = null,
        ?array $keywords = null,
    ): Article {
        $start = new \DateTimeImmutable(self::START);
        $article = new Article($title, 'https://example.com/' . $id, $source, $start->modify($fetched));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);
        $article->setPublishedAt($published === null ? null : $start->modify($published));
        $article->setSentimentScore($sentiment);
        $article->setFingerprint($fingerprint);
        $article->setKeywords($keywords);

        return $article;
    }
}
