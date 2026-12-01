<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Mercure;

use App\Article\Entity\Article;
use App\Article\Event\ArticleCreated;
use App\Article\Mercure\ArticleCreatedMercureSubscriber;
use App\Article\Mercure\MercurePublisherServiceInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[CoversClass(ArticleCreatedMercureSubscriber::class)]
#[UsesClass(ArticleCreated::class)]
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
        $category = new Category('Tech', 'tech', 10, '#3B82F6');
        $source = new Source('Test', 'https://example.com/feed', $category, new \DateTimeImmutable());
        $article = new Article('Test', 'https://example.com/1', $source, new \DateTimeImmutable());

        $mercure = $this->createMock(MercurePublisherServiceInterface::class);
        $mercure->expects(self::once())
            ->method('publishArticleCreated')
            ->with($article);

        $subscriber = new ArticleCreatedMercureSubscriber($mercure);
        $subscriber->onArticleCreated(new ArticleCreated($article));
    }
}
