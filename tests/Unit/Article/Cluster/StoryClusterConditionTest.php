<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryClusterCondition;
use App\Article\Cluster\StoryFilter;
use App\User\Repository\MuteRuleRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryClusterCondition::class)]
#[CoversClass(StoryFilter::class)]
#[UsesClass(MuteRuleRepository::class)]
final class StoryClusterConditionTest extends TestCase
{
    public function testWithoutFiltersTheLowestMemberStandsForTheStory(): void
    {
        self::assertSame(
            '(a.cluster IS NULL OR NOT EXISTS (SELECT 1 FROM App\Article\Entity\Article sm_a'
            . ' WHERE IDENTITY(sm_a.cluster) = IDENTITY(a.cluster) AND sm_a.id < a.id))',
            StoryClusterCondition::representative('a', StoryFilter::none()),
        );
    }

    public function testTheEarlierMemberMustPassTheListFilters(): void
    {
        $filter = StoryFilter::none()
            ->inCategory('cat')
            ->unreadFor('currentUser')
            ->fetchedAfter('since')
            ->sentimentAtLeast('low')
            ->sentimentAtMost('high');

        self::assertSame(
            '(x.cluster IS NULL OR NOT EXISTS (SELECT 1 FROM App\Article\Entity\Article sm_x'
            . ' WHERE IDENTITY(sm_x.cluster) = IDENTITY(x.cluster) AND sm_x.id < x.id'
            . ' AND IDENTITY(sm_x.category) IN (SELECT c_sm_x.id FROM App\Shared\Entity\Category c_sm_x WHERE c_sm_x.slug = :cat)'
            . ' AND NOT EXISTS (SELECT 1 FROM App\User\Entity\UserArticleRead r_sm_x WHERE r_sm_x.article = sm_x AND r_sm_x.user = :currentUser)'
            . ' AND sm_x.fetchedAt > :since'
            . ' AND (sm_x.sentimentScore IS NULL OR sm_x.sentimentScore >= :low)'
            . ' AND (sm_x.sentimentScore IS NULL OR sm_x.sentimentScore <= :high)))',
            StoryClusterCondition::representative('x', $filter),
        );
    }

    public function testCategoryListsAndGroupedCountsCompareTheMembersCategory(): void
    {
        self::assertSame(
            [
                'IDENTITY(m.category) IN (SELECT c_m.id FROM App\Shared\Entity\Category c_m WHERE c_m.slug IN (:cats))',
                'IDENTITY(m.category) = IDENTITY(l.category)',
            ],
            StoryFilter::none()->inCategories('cats')->sameCategoryAsList()->conditions('m', 'l'),
        );
    }

    public function testMuteRulesApplyToTheMember(): void
    {
        self::assertSame(
            [MuteRuleRepository::notMutedCondition('m', 'muteUser')],
            StoryFilter::none()->notMutedFor('muteUser')->conditions('m', 'l'),
        );
    }

    public function testFiltersAreImmutable(): void
    {
        $none = StoryFilter::none();
        $none->unreadFor('user');

        self::assertSame([], $none->conditions('m', 'l'));
    }
}
