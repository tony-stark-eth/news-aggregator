<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Tool;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Mcp\McpCaller;
use App\Mcp\McpJson;
use App\Mcp\Tool\ArticleStateTools;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

#[CoversClass(ArticleStateTools::class)]
#[UsesClass(McpCaller::class)]
#[UsesClass(McpJson::class)]
final class ArticleStateToolsTest extends TestCase
{
    private User $user;

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->user = new User('mcp@example.com', 'hashed');
        $this->now = new \DateTimeImmutable('2026-12-03T10:00:00+00:00');
    }

    public function testBookmarkNeedsATokenUser(): void
    {
        $bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->expects(self::never())->method('save');
        $bookmarks->expects(self::never())->method('remove');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('An API token is required.');

        $this->tools(signedIn: false, bookmarks: $bookmarks)->bookmarkArticle(1);
    }

    public function testMarkReadNeedsATokenUser(): void
    {
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->expects(self::never())->method('save');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('An API token is required.');

        $this->tools(signedIn: false, reads: $reads)->markRead([1]);
    }

    public function testBookmarkOfAnUnknownArticleIsAToolError(): void
    {
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findById')->with(42)->willReturn(null);
        $bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->expects(self::never())->method('findByUserAndArticle');
        $bookmarks->expects(self::never())->method('save');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('There is no article with id 42.');

        $this->tools(articles: $articles, bookmarks: $bookmarks)->bookmarkArticle(42);
    }

    public function testBookmarkingSavesANewBookmarkAndFlushes(): void
    {
        $article = $this->article(5);
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findById')->willReturn($article);
        $bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->expects(self::once())->method('findByUserAndArticle')->with($this->user, $article)->willReturn(null);
        $bookmarks->expects(self::never())->method('remove');
        $bookmarks->expects(self::once())->method('save')->with(self::callback(
            fn (UserArticleBookmark $bookmark): bool => $bookmark->getUser() === $this->user
                && $bookmark->getArticle() === $article
                && $bookmark->getCreatedAt()->getTimestamp() === $this->now->getTimestamp(),
        ), true);

        $result = $this->tools(articles: $articles, bookmarks: $bookmarks)->bookmarkArticle(5);

        self::assertSame('{"id":5,"title":"Title 5","bookmarked":true,"changed":true}', $this->text($result));
    }

    public function testBookmarkingAnAlreadyBookmarkedArticleChangesNothing(): void
    {
        $article = $this->article(5);
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findById')->willReturn($article);
        $bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->method('findByUserAndArticle')->willReturn(new UserArticleBookmark($this->user, $article, $this->now));
        $bookmarks->expects(self::never())->method('save');
        $bookmarks->expects(self::never())->method('remove');

        $result = $this->tools(articles: $articles, bookmarks: $bookmarks)->bookmarkArticle(5, true);

        self::assertSame('{"id":5,"title":"Title 5","bookmarked":true,"changed":false}', $this->text($result));
    }

    public function testRemovingABookmarkDeletesIt(): void
    {
        $article = $this->article(5);
        $existing = new UserArticleBookmark($this->user, $article, $this->now);
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findById')->willReturn($article);
        $bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->method('findByUserAndArticle')->willReturn($existing);
        $bookmarks->expects(self::once())->method('remove')->with($existing, true);
        $bookmarks->expects(self::never())->method('save');

        $result = $this->tools(articles: $articles, bookmarks: $bookmarks)->bookmarkArticle(5, false);

        self::assertSame('{"id":5,"title":"Title 5","bookmarked":false,"changed":true}', $this->text($result));
    }

    public function testRemovingAMissingBookmarkChangesNothing(): void
    {
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findById')->willReturn($this->article(5));
        $bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->method('findByUserAndArticle')->willReturn(null);
        $bookmarks->expects(self::never())->method('save');
        $bookmarks->expects(self::never())->method('remove');

        $result = $this->tools(articles: $articles, bookmarks: $bookmarks)->bookmarkArticle(5, false);

        self::assertSame('{"id":5,"title":"Title 5","bookmarked":false,"changed":false}', $this->text($result));
    }

    public function testMarkReadSortsIdsIntoMarkedAlreadyReadAndUnknown(): void
    {
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findByIds')->with([1, 2, 3, 4, 9])
            ->willReturn([$this->article(3), $this->article(1), $this->article(2)]);
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->expects(self::once())->method('findReadArticleIdsForUser')->with($this->user, [1, 2, 3, 4, 9])
            ->willReturn([
                2 => true,
                9 => true,
            ]);
        $saved = [];
        $reads->expects(self::exactly(2))->method('save')->willReturnCallback(function (UserArticleRead $read, bool $flush = false) use (&$saved): void {
            self::assertFalse($flush);
            self::assertSame($this->user, $read->getUser());
            self::assertSame($this->now, $read->getReadAt());
            $saved[] = $read->getArticle()->getId();
        });
        $reads->expects(self::once())->method('flush');

        $result = $this->tools(articles: $articles, reads: $reads)->markRead([1, 2, 3, 4, 9]);

        self::assertSame([3, 1], $saved);
        // 9 is read but no longer an article: it is unknown, not "already read"
        self::assertSame('{"marked":[3,1],"alreadyRead":[2],"unknown":[4,9]}', $this->text($result));
    }

    public function testMarkReadDropsDuplicatesAndNonIntegers(): void
    {
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findByIds')->with([7, 8])->willReturn([$this->article(7), $this->article(8)]);
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->expects(self::once())->method('findReadArticleIdsForUser')->with($this->user, [7, 8])->willReturn([]);
        $reads->expects(self::exactly(2))->method('save');
        $reads->expects(self::once())->method('flush');

        $result = $this->tools(articles: $articles, reads: $reads)->markRead([7, 'x', 7, 1.5, null, '9', 8, 7]);

        self::assertSame('{"marked":[7,8],"alreadyRead":[],"unknown":[]}', $this->text($result));
    }

    public function testNothingToFlushWhenEverythingWasRead(): void
    {
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findByIds')->willReturn([$this->article(1), $this->article(2)]);
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->method('findReadArticleIdsForUser')->willReturn([
            1 => true,
            2 => true,
        ]);
        $reads->expects(self::never())->method('save');
        $reads->expects(self::never())->method('flush');

        $result = $this->tools(articles: $articles, reads: $reads)->markRead([1, 2]);

        self::assertSame('{"marked":[],"alreadyRead":[1,2],"unknown":[]}', $this->text($result));
    }

    public function testNothingToFlushWhenNoArticleExists(): void
    {
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findByIds')->willReturn([]);
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->method('findReadArticleIdsForUser')->willReturn([]);
        $reads->expects(self::never())->method('save');
        $reads->expects(self::never())->method('flush');

        $result = $this->tools(articles: $articles, reads: $reads)->markRead([5, 6]);

        self::assertSame('{"marked":[],"alreadyRead":[],"unknown":[5,6]}', $this->text($result));
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function noIds(): iterable
    {
        yield 'empty' => [[]];
        yield 'only strings' => [['1', 'a']];
        yield 'only null' => [[null]];
    }

    /**
     * @param array<mixed> $ids
     */
    #[DataProvider('noIds')]
    public function testMarkReadWithoutIdsIsAToolError(array $ids): void
    {
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->expects(self::never())->method('findReadArticleIdsForUser');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('Give at least one article id.');

        $this->tools(reads: $reads)->markRead($ids);
    }

    public function testMarkReadAllowsTheMaximumOfIds(): void
    {
        $ids = range(1, ArticleStateTools::MAX_IDS);
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findByIds')->with($ids)->willReturn([]);
        $reads = $this->createStub(UserArticleReadRepositoryInterface::class);
        $reads->method('findReadArticleIdsForUser')->willReturn([]);

        $result = $this->decode($this->tools(articles: $articles, reads: $reads)->markRead($ids));

        self::assertIsArray($result['unknown']);
        self::assertCount(ArticleStateTools::MAX_IDS, $result['unknown']);
    }

    public function testMarkReadRefusesMoreThanTheMaximum(): void
    {
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::never())->method('findByIds');
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->expects(self::never())->method('findReadArticleIdsForUser');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('At most 50 ids per call.');

        $this->tools(articles: $articles, reads: $reads)->markRead(range(1, ArticleStateTools::MAX_IDS + 1));
    }

    public function testDuplicatesDoNotCountTowardsTheMaximum(): void
    {
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findByIds')->willReturn([]);
        $reads = $this->createStub(UserArticleReadRepositoryInterface::class);
        $reads->method('findReadArticleIdsForUser')->willReturn([]);

        $result = $this->decode($this->tools(articles: $articles, reads: $reads)->markRead(array_fill(0, 80, 3)));

        self::assertSame([3], $result['unknown']);
    }

    private function tools(
        bool $signedIn = true,
        ?ArticleRepositoryInterface $articles = null,
        ?UserArticleBookmarkRepositoryInterface $bookmarks = null,
        ?UserArticleReadRepositoryInterface $reads = null,
    ): ArticleStateTools {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($signedIn ? $this->user : null);
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($this->now);

        return new ArticleStateTools(
            new McpCaller($security),
            $articles ?? $this->createStub(ArticleRepositoryInterface::class),
            $bookmarks ?? $this->createStub(UserArticleBookmarkRepositoryInterface::class),
            $reads ?? $this->createStub(UserArticleReadRepositoryInterface::class),
            $clock,
        );
    }

    /**
     * @return array<mixed>
     */
    private function decode(TextContent $content): array
    {
        $data = json_decode($this->text($content), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function text(TextContent $content): string
    {
        self::assertIsString($content->text);

        return $content->text;
    }

    private function article(int $id): Article
    {
        $category = new Category('Tech', 'tech', 1, '#000000');
        $article = new Article('Title ' . $id, 'https://example.com/' . $id, new Source('Source', 'https://example.com/feed', $category, new \DateTimeImmutable()), new \DateTimeImmutable('2026-12-01T00:00:00+00:00'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }
}
