<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Tool;

use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Chat\Tool\BestStoryMembers;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BestStoryMembers::class)]
#[UsesClass(StoryCluster::class)]
final class BestStoryMembersTest extends TestCase
{
    public function testKeepsTheBestScoringMemberOfEachStory(): void
    {
        $storyA = $this->story(1);
        $storyB = $this->story(2);
        $articles = [
            $this->article(10, $storyA),
            $this->article(11, $storyA),
            $this->article(12, null),
            $this->article(13, $storyB),
            $this->article(14, null),
            $this->article(15, $storyB),
        ];
        $scores = [
            10 => 0.4,
            11 => 0.9,
            12 => 0.5,
            13 => 0.2,
            14 => 0.8,
            15 => 0.3,
        ];

        $picked = BestStoryMembers::pick($articles, $scores, 10);

        self::assertSame([11, 14, 12, 15], $this->ids($picked));
    }

    public function testTheLimitCountsStoriesNotCopies(): void
    {
        $story = $this->story(1);
        $articles = [$this->article(1, $story), $this->article(2, $story), $this->article(3, null), $this->article(4, null)];

        $picked = BestStoryMembers::pick($articles, [
            1 => 0.9,
            2 => 0.8,
            3 => 0.7,
            4 => 0.6,
        ], 2);

        self::assertSame([1, 3], $this->ids($picked));
    }

    public function testAnArticleWithoutAScoreRanksLast(): void
    {
        $articles = [$this->article(1, null), $this->article(2, null)];

        $picked = BestStoryMembers::pick($articles, [
            2 => 0.1,
        ], 5);

        self::assertSame([2, 1], $this->ids($picked));
    }

    /**
     * @param list<Article> $articles
     *
     * @return list<int|null>
     */
    private function ids(array $articles): array
    {
        return array_map(static fn (Article $article): ?int => $article->getId(), $articles);
    }

    private function story(int $id): StoryCluster
    {
        $story = new StoryCluster(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-01'));
        new \ReflectionProperty(StoryCluster::class, 'id')->setValue($story, $id);

        return $story;
    }

    private function article(int $id, ?StoryCluster $story): Article
    {
        $source = new Source('Wire', 'https://example.com/feed', new Category('World', 'world', 1, '#3B82F6'), new \DateTimeImmutable('2026-12-01'));
        $article = new Article('Title ' . $id, 'https://example.com/' . $id, $source, new \DateTimeImmutable('2026-12-01'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);
        new \ReflectionProperty(Article::class, 'cluster')->setValue($article, $story);

        return $article;
    }
}
