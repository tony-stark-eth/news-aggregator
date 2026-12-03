<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryArticle;
use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Article\ValueObject\Url;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryArticle::class)]
#[UsesClass(Article::class)]
#[UsesClass(StoryCluster::class)]
#[UsesClass(Url::class)]
#[UsesClass(Source::class)]
#[UsesClass(Category::class)]
final class StoryArticleTest extends TestCase
{
    public function testTakesTheFieldsOfAStoredArticle(): void
    {
        $article = $this->article();
        $article->setPublishedAt(new \DateTimeImmutable('2026-12-03 08:00:00'));
        $article->setKeywords(['Warren Buffett', 'Omaha']);
        $article->setFingerprint('abc');
        $cluster = new StoryCluster(new \DateTimeImmutable('2026-12-03 08:00:00'), new \DateTimeImmutable('2026-12-03 09:00:00'));
        new \ReflectionProperty(StoryCluster::class, 'id')->setValue($cluster, 4);
        new \ReflectionProperty(Article::class, 'cluster')->setValue($article, $cluster);

        $story = StoryArticle::fromArticle($article);

        self::assertSame(12, $story->id);
        self::assertSame(3, $story->sourceId);
        self::assertSame('Buffett ist tot', $story->title);
        self::assertSame(['Warren Buffett', 'Omaha'], $story->keywords);
        self::assertSame('abc', $story->fingerprint);
        self::assertEquals(new \DateTimeImmutable('2026-12-03 08:00:00'), $story->seenAt);
        self::assertSame(4, $story->clusterId);
    }

    public function testFallsBackToTitleFetchTimeAndNoKeywords(): void
    {
        $article = $this->article();
        $article->setTitleOriginal(null);

        $story = StoryArticle::fromArticle($article);

        self::assertSame('Buffett is dead', $story->title);
        self::assertSame([], $story->keywords);
        self::assertEquals(new \DateTimeImmutable('2026-12-03 09:00:00'), $story->seenAt);
        self::assertNull($story->clusterId);
    }

    public function testAnArticleThatIsNotStoredCannotJoin(): void
    {
        $this->expectException(\LogicException::class);

        StoryArticle::fromArticle(new Article('x', 'https://example.com/x', $this->source(), new \DateTimeImmutable('2026-12-03 09:00:00')));
    }

    private function article(): Article
    {
        $article = new Article('Buffett is dead', 'https://example.com/buffett', $this->source(), new \DateTimeImmutable('2026-12-03 09:00:00'));
        $article->setTitleOriginal('Buffett ist tot');
        new \ReflectionProperty(Article::class, 'id')->setValue($article, 12);

        return $article;
    }

    private function source(): Source
    {
        $source = new Source('Wire', 'https://example.com/feed', new Category('World', 'world', 1, '#000000'), new \DateTimeImmutable('2026-12-01'));
        new \ReflectionProperty(Source::class, 'id')->setValue($source, 3);

        return $source;
    }
}
