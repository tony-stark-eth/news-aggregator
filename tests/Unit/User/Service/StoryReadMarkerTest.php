<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Service;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleReadRepositoryInterface;
use App\User\Service\StoryReadMarker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(StoryReadMarker::class)]
final class StoryReadMarkerTest extends TestCase
{
    public function testMarksTheVisibleMembersThatAreStillUnread(): void
    {
        $user = new User('reader@example.com', 'hashed');
        $members = [$this->article(3), $this->article(5), $this->article(8)];
        $now = new \DateTimeImmutable('2026-12-03 12:00:00');

        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findStoryMembers')->with(42, $user)->willReturn($members);

        $saved = [];
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->expects(self::once())->method('findReadArticleIdsForUser')->with($user, [3, 5, 8])->willReturn([
            5 => true,
        ]);
        $reads->expects(self::exactly(2))->method('save')->willReturnCallback(
            static function (UserArticleRead $read, bool $flush = false) use (&$saved): void {
                self::assertFalse($flush);
                $saved[] = $read;
            },
        );
        $reads->expects(self::once())->method('flush');

        $marked = new StoryReadMarker($articles, $reads, new MockClock($now))->markRead($user, 42);

        self::assertSame(2, $marked);
        self::assertSame([$members[0], $members[2]], array_map(static fn (UserArticleRead $read): Article => $read->getArticle(), $saved));
        self::assertSame($user, $saved[0]->getUser());
        self::assertEquals($now, $saved[1]->getReadAt());
    }

    public function testAStoryWithoutUnreadMembersMarksNothing(): void
    {
        $user = new User('reader@example.com', 'hashed');
        $articles = self::createStub(ArticleRepositoryInterface::class);
        $articles->method('findStoryMembers')->willReturn([$this->article(3)]);
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->method('findReadArticleIdsForUser')->willReturn([
            3 => true,
        ]);
        $reads->expects(self::never())->method('save');

        self::assertSame(0, new StoryReadMarker($articles, $reads, new MockClock())->markRead($user, 42));
    }

    private function article(int $id): Article
    {
        $source = new Source('Source', 'https://example.com/feed.xml', new Category('World', 'world', 10, '#3B82F6'), new \DateTimeImmutable());
        $article = new Article('Title ' . $id, 'https://example.com/' . $id, $source, new \DateTimeImmutable());
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }
}
