<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Fever;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\ReaderApi\Fever\FeverMark;
use App\ReaderApi\Fever\FeverMarker;
use App\ReaderApi\Repository\ReaderArticleRepositoryInterface;
use App\ReaderApi\ValueObject\ReadBefore;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(FeverMarker::class)]
#[CoversClass(ReadBefore::class)]
// Each test sets expectations on the repositories it touches; the others are mocks so that a test can forbid calls
#[AllowMockObjectsWithoutExpectations]
final class FeverMarkerTest extends TestCase
{
    private ArticleRepositoryInterface&MockObject $articles;

    private ReaderArticleRepositoryInterface&MockObject $reader;

    private UserArticleReadRepositoryInterface&MockObject $reads;

    private UserArticleBookmarkRepositoryInterface&MockObject $bookmarks;

    private MockClock $clock;

    private User $user;

    private Article $article;

    private FeverMarker $marker;

    protected function setUp(): void
    {
        $this->articles = $this->createMock(ArticleRepositoryInterface::class);
        $this->reader = $this->createMock(ReaderArticleRepositoryInterface::class);
        $this->reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $this->bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $this->clock = new MockClock(new \DateTimeImmutable('2026-12-03 10:00:00', new \DateTimeZone('Europe/Berlin')));
        $this->user = new User('reader@example.com', 'x');
        $source = new Source('Feed', 'https://example.com/feed.xml', new Category('Tech', 'tech', 1, '#000000'), new \DateTimeImmutable('2026-12-01'));
        $this->article = new Article('Title', 'https://example.com/a', $source, new \DateTimeImmutable('2026-12-03'));
        $this->articles->method('findById')->willReturnCallback(fn (int $id): ?Article => $id === 7 ? $this->article : null);

        $this->marker = new FeverMarker($this->articles, $this->reader, $this->reads, $this->bookmarks, $this->clock);
    }

    public function testMarkingAnItemReadWritesAReadMark(): void
    {
        $this->reads->expects(self::once())->method('findByUserAndArticle')->with($this->user, $this->article)->willReturn(null);
        $this->reads->expects(self::once())->method('save')->with(self::callback(
            fn (UserArticleRead $read): bool => $read->getUser() === $this->user && $read->getArticle() === $this->article && $read->getReadAt()->format('c') === '2026-12-03T10:00:00+01:00',
        ), true);
        $this->reads->expects(self::never())->method('remove');

        self::assertSame('unread_item_ids', $this->marker->mark($this->user, new FeverMark('item', 'read', 7)));
    }

    public function testMarkingAReadItemReadAgainChangesNothing(): void
    {
        $this->reads->method('findByUserAndArticle')->willReturn(new UserArticleRead($this->user, $this->article, $this->clock->now()));
        $this->reads->expects(self::never())->method('save');
        $this->reads->expects(self::never())->method('remove');

        self::assertSame('unread_item_ids', $this->marker->mark($this->user, new FeverMark('item', 'read', 7)));
    }

    public function testMarkingAnItemUnreadRemovesTheReadMark(): void
    {
        $read = new UserArticleRead($this->user, $this->article, $this->clock->now());
        $this->reads->expects(self::once())->method('findByUserAndArticle')->with($this->user, $this->article)->willReturn($read);
        $this->reads->expects(self::once())->method('remove')->with($read, true);
        $this->reads->expects(self::never())->method('save');

        self::assertSame('unread_item_ids', $this->marker->mark($this->user, new FeverMark('item', 'unread', 7)));
    }

    public function testMarkingAnUnreadItemUnreadChangesNothing(): void
    {
        $this->reads->method('findByUserAndArticle')->willReturn(null);
        $this->reads->expects(self::never())->method('remove');
        $this->reads->expects(self::never())->method('save');

        self::assertSame('unread_item_ids', $this->marker->mark($this->user, new FeverMark('item', 'unread', 7)));
    }

    public function testSavingAnItemBookmarksIt(): void
    {
        $this->bookmarks->expects(self::once())->method('findByUserAndArticle')->with($this->user, $this->article)->willReturn(null);
        $this->bookmarks->expects(self::once())->method('save')->with(self::callback(
            fn (UserArticleBookmark $bookmark): bool => $bookmark->getUser() === $this->user && $bookmark->getArticle() === $this->article,
        ), true);
        $this->bookmarks->expects(self::never())->method('remove');

        self::assertSame('saved_item_ids', $this->marker->mark($this->user, new FeverMark('item', 'saved', 7)));
    }

    public function testSavingASavedItemChangesNothing(): void
    {
        $this->bookmarks->method('findByUserAndArticle')->willReturn(new UserArticleBookmark($this->user, $this->article, $this->clock->now()));
        $this->bookmarks->expects(self::never())->method('save');
        $this->bookmarks->expects(self::never())->method('remove');

        self::assertSame('saved_item_ids', $this->marker->mark($this->user, new FeverMark('item', 'saved', 7)));
    }

    public function testUnsavingAnItemRemovesTheBookmark(): void
    {
        $bookmark = new UserArticleBookmark($this->user, $this->article, $this->clock->now());
        $this->bookmarks->expects(self::once())->method('findByUserAndArticle')->with($this->user, $this->article)->willReturn($bookmark);
        $this->bookmarks->expects(self::once())->method('remove')->with($bookmark, true);
        $this->bookmarks->expects(self::never())->method('save');

        self::assertSame('saved_item_ids', $this->marker->mark($this->user, new FeverMark('item', 'unsaved', 7)));
    }

    public function testUnsavingAnUnsavedItemChangesNothing(): void
    {
        $this->bookmarks->method('findByUserAndArticle')->willReturn(null);
        $this->bookmarks->expects(self::never())->method('remove');
        $this->bookmarks->expects(self::never())->method('save');

        self::assertSame('saved_item_ids', $this->marker->mark($this->user, new FeverMark('item', 'unsaved', 7)));
    }

    public function testAnUnknownItemOrStateChangesNothing(): void
    {
        $this->reads->expects(self::never())->method('findByUserAndArticle');
        $this->bookmarks->expects(self::never())->method('findByUserAndArticle');

        self::assertNull($this->marker->mark($this->user, new FeverMark('item', 'read', 8)));
        self::assertNull($this->marker->mark($this->user, new FeverMark('item', 'starred', 7)));
    }

    /**
     * @return iterable<string, array{FeverMark, ?int, ?int}>
     */
    public static function bulkMarks(): iterable
    {
        yield 'a feed' => [new FeverMark('feed', 'read', 4, 1796288400), 4, null];
        yield 'a group' => [new FeverMark('group', 'read', 2, 1796288400), null, 2];
        yield 'every group' => [new FeverMark('group', 'read', 0, 1796288400), null, null];
    }

    #[DataProvider('bulkMarks')]
    public function testAFeedOrGroupIsMarkedReadUpToBefore(FeverMark $mark, ?int $sourceId, ?int $categoryId): void
    {
        $this->reader->expects(self::once())->method('markReadBefore')->with($this->user, self::callback(
            static fn (ReadBefore $scope): bool => $scope->sourceId === $sourceId
                && $scope->categoryId === $categoryId
                && $scope->before->format('Y-m-d H:i:s e') === '2026-12-03 10:00:00 Europe/Berlin',
        ), $this->clock->now())->willReturn(3);

        self::assertSame('unread_item_ids', $this->marker->mark($this->user, $mark));
    }

    public function testWithoutBeforeEverythingUpToNowIsMarked(): void
    {
        $this->reader->expects(self::once())->method('markReadBefore')->with($this->user, self::callback(
            fn (ReadBefore $scope): bool => $scope->before->format('c') === '2026-12-03T10:00:00+01:00' && $scope->sourceId === 4,
        ))->willReturn(0);

        self::assertSame('unread_item_ids', $this->marker->mark($this->user, new FeverMark('feed', 'read', 4)));
    }

    /**
     * @return iterable<string, array{FeverMark}>
     */
    public static function ignoredMarks(): iterable
    {
        yield 'sparks' => [new FeverMark('group', 'read', -1, 1796288400)];
        yield 'feed 0' => [new FeverMark('feed', 'read', 0, 1796288400)];
        yield 'a feed unread' => [new FeverMark('feed', 'unread', 4, 1796288400)];
        yield 'a group saved' => [new FeverMark('group', 'saved', 2, 1796288400)];
        yield 'an unknown type' => [new FeverMark('link', 'read', 2, 1796288400)];
    }

    #[DataProvider('ignoredMarks')]
    public function testOtherBulkMarksChangeNothing(FeverMark $mark): void
    {
        $this->reader->expects(self::never())->method('markReadBefore');

        self::assertNull($this->marker->mark($this->user, $mark));
    }
}
