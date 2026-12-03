<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Mercure;

use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Article\Event\ArticleCreated;
use App\Article\Mercure\ArticleCreatedMercureSubscriber;
use App\Article\Mercure\MercurePublisherServiceInterface;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[CoversClass(ArticleCreatedMercureSubscriber::class)]
#[UsesClass(ArticleCreated::class)]
#[UsesClass(StoryCluster::class)]
final class ArticleCreatedMercureSubscriberTest extends TestCase
{
    public function testSubscribesToArticleCreatedEvent(): void
    {
        $attributes = new ReflectionMethod(ArticleCreatedMercureSubscriber::class, 'onArticleCreated')
            ->getAttributes(AsEventListener::class);

        self::assertCount(1, $attributes);
        self::assertSame(ArticleCreated::class, $attributes[0]->newInstance()->event);
    }

    public function testOnArticleCreatedPublishesMercureUpdate(): void
    {
        $article = $this->article(1);

        $mercure = $this->createMock(MercurePublisherServiceInterface::class);
        $mercure->expects(self::once())->method('publishArticleCreated')->with($article);
        $mercure->expects(self::never())->method('publishStoryUpdated');
        $stories = $this->createMock(StoryClusterRepositoryInterface::class);
        $stories->expects(self::never())->method('findByArticle');

        new ArticleCreatedMercureSubscriber($mercure, $stories)->onArticleCreated(new ArticleCreated($article));
    }

    public function testAnArticleThatJoinedAStoryUpdatesTheStory(): void
    {
        $story = $this->story(4);

        $mercure = $this->createMock(MercurePublisherServiceInterface::class);
        $mercure->expects(self::never())->method('publishArticleCreated');
        $mercure->expects(self::once())->method('publishStoryUpdated')->with($story, [3, 8]);
        $stories = $this->createMock(StoryClusterRepositoryInterface::class);
        $stories->expects(self::once())->method('findByArticle')->with(8)->willReturn($story);
        $stories->expects(self::once())->method('findMemberIds')->with(4)->willReturn([3, 8]);

        new ArticleCreatedMercureSubscriber($mercure, $stories)->onArticleCreated(new ArticleCreated($this->article(8), true));
    }

    public function testAStoryThatIsGoneAnnouncesTheArticle(): void
    {
        $article = $this->article(8);

        $mercure = $this->createMock(MercurePublisherServiceInterface::class);
        $mercure->expects(self::once())->method('publishArticleCreated')->with($article);
        $mercure->expects(self::never())->method('publishStoryUpdated');
        $stories = $this->createStub(StoryClusterRepositoryInterface::class);
        $stories->method('findByArticle')->willReturn(null);

        new ArticleCreatedMercureSubscriber($mercure, $stories)->onArticleCreated(new ArticleCreated($article, true));
    }

    public function testAnUnsavedArticleIsAnnouncedWithoutALookup(): void
    {
        $article = $this->article(null);

        $mercure = $this->createMock(MercurePublisherServiceInterface::class);
        $mercure->expects(self::once())->method('publishArticleCreated')->with($article);
        $stories = $this->createMock(StoryClusterRepositoryInterface::class);
        $stories->expects(self::never())->method('findByArticle');

        new ArticleCreatedMercureSubscriber($mercure, $stories)->onArticleCreated(new ArticleCreated($article, true));
    }

    private function article(?int $id): Article
    {
        $category = new Category('Tech', 'tech', 10, '#3B82F6');
        $source = new Source('Test', 'https://example.com/feed', $category, new \DateTimeImmutable());
        $article = new Article('Test', 'https://example.com/' . ($id ?? 0), $source, new \DateTimeImmutable());
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }

    private function story(int $id): StoryCluster
    {
        $story = new StoryCluster(new \DateTimeImmutable(), new \DateTimeImmutable());
        new \ReflectionProperty(StoryCluster::class, 'id')->setValue($story, $id);

        return $story;
    }
}
