<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\ReaderApi\GoogleReader\EditTag;
use App\ReaderApi\GoogleReader\GoogleReaderMarker;
use App\ReaderApi\GoogleReader\RawParameters;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(GoogleReaderMarker::class)]
// Each test sets expectations on the repositories it touches; the others are mocks so that a test can forbid calls
#[AllowMockObjectsWithoutExpectations]
final class GoogleReaderMarkerTest extends TestCase
{
    private const string READ = 'user/-/state/com.google/read';

    private const string STARRED = 'user/-/state/com.google/starred';

    private ArticleRepositoryInterface&MockObject $articles;

    private UserArticleReadRepositoryInterface&MockObject $reads;

    private UserArticleBookmarkRepositoryInterface&MockObject $bookmarks;

    private MockClock $clock;

    private User $user;

    private Article $first;

    private Article $second;

    private GoogleReaderMarker $marker;

    protected function setUp(): void
    {
        $this->articles = $this->createMock(ArticleRepositoryInterface::class);
        $this->reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $this->bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $this->clock = new MockClock(new \DateTimeImmutable('2026-12-03 10:00:00', new \DateTimeZone('Europe/Berlin')));
        $this->user = new User('reader@example.com', 'x');
        $source = new Source('Feed', 'https://example.com/feed.xml', new Category('Tech', 'tech', 1, '#000000'), new \DateTimeImmutable('2026-12-01'));
        $this->first = $this->article($source, 1);
        $this->second = $this->article($source, 2);

        $this->marker = new GoogleReaderMarker($this->articles, $this->reads, $this->bookmarks, $this->clock);
    }

    public function testMarkingReadWritesReadMarksForTheVisibleUnreadItems(): void
    {
        $this->articles->expects(self::once())->method('findByIds')->with([1, 2, 3], $this->user)->willReturn([$this->first, $this->second]);
        $this->reads->expects(self::once())->method('findReadArticleIdsForUser')->with($this->user, [1, 2])->willReturn([
            2 => true,
        ]);
        $this->reads->expects(self::once())->method('save')->with(self::callback(
            fn (UserArticleRead $read): bool => $read->getUser() === $this->user && $read->getArticle() === $this->first && $read->getReadAt()->format('c') === '2026-12-03T10:00:00+01:00',
        ));
        $this->reads->expects(self::never())->method('remove');
        $this->reads->expects(self::once())->method('flush');
        $this->bookmarks->expects(self::never())->method('getBookmarkedArticleIds');
        $this->bookmarks->expects(self::never())->method('flush');

        $this->marker->editTag($this->user, $this->edit('i=1&i=2&i=3&a=' . self::READ));
    }

    public function testMarkingUnreadRemovesTheReadMarksThatExist(): void
    {
        $read = new UserArticleRead($this->user, $this->second, $this->clock->now());
        $this->articles->method('findByIds')->willReturn([$this->first, $this->second]);
        $this->reads->method('findReadArticleIdsForUser')->willReturn([
            2 => true,
        ]);
        $this->reads->expects(self::once())->method('findByUserAndArticle')->with($this->user, $this->second)->willReturn($read);
        $this->reads->expects(self::once())->method('remove')->with($read);
        $this->reads->expects(self::never())->method('save');
        $this->reads->expects(self::once())->method('flush');

        $this->marker->editTag($this->user, $this->edit('i=1&i=2&r=' . self::READ));
    }

    public function testAReadMarkThatVanishedMeanwhileIsNotRemoved(): void
    {
        $this->articles->method('findByIds')->willReturn([$this->first]);
        $this->reads->method('findReadArticleIdsForUser')->willReturn([
            1 => true,
        ]);
        $this->reads->method('findByUserAndArticle')->willReturn(null);
        $this->reads->expects(self::never())->method('remove');

        $this->marker->editTag($this->user, $this->edit('i=1&a=user/-/state/com.google/kept-unread'));
    }

    public function testStarringBookmarksTheItemsNotBookmarkedYet(): void
    {
        $this->articles->method('findByIds')->willReturn([$this->first, $this->second]);
        $this->bookmarks->expects(self::once())->method('getBookmarkedArticleIds')->with($this->user, [1, 2])->willReturn([
            1 => true,
        ]);
        $this->bookmarks->expects(self::once())->method('save')->with(self::callback(
            fn (UserArticleBookmark $bookmark): bool => $bookmark->getUser() === $this->user && $bookmark->getArticle() === $this->second && $bookmark->getCreatedAt()->format('c') === '2026-12-03T10:00:00+01:00',
        ));
        $this->bookmarks->expects(self::never())->method('remove');
        $this->bookmarks->expects(self::once())->method('flush');
        $this->reads->expects(self::never())->method('findReadArticleIdsForUser');
        $this->reads->expects(self::never())->method('flush');

        $this->marker->editTag($this->user, $this->edit('i=1&i=2&a=' . self::STARRED));
    }

    public function testUnstarringRemovesTheBookmarksThatExist(): void
    {
        $bookmark = new UserArticleBookmark($this->user, $this->first, $this->clock->now());
        $this->articles->method('findByIds')->willReturn([$this->first, $this->second]);
        $this->bookmarks->method('getBookmarkedArticleIds')->willReturn([
            1 => true,
        ]);
        $this->bookmarks->expects(self::once())->method('findByUserAndArticle')->with($this->user, $this->first)->willReturn($bookmark);
        $this->bookmarks->expects(self::once())->method('remove')->with($bookmark);
        $this->bookmarks->expects(self::never())->method('save');
        $this->bookmarks->expects(self::once())->method('flush');

        $this->marker->editTag($this->user, $this->edit('i=1&i=2&r=' . self::STARRED));
    }

    public function testABookmarkThatVanishedMeanwhileIsNotRemoved(): void
    {
        $this->articles->method('findByIds')->willReturn([$this->first]);
        $this->bookmarks->method('getBookmarkedArticleIds')->willReturn([
            1 => true,
        ]);
        $this->bookmarks->method('findByUserAndArticle')->willReturn(null);
        $this->bookmarks->expects(self::never())->method('remove');

        $this->marker->editTag($this->user, $this->edit('i=1&r=' . self::STARRED));
    }

    public function testReadAndStarredChangeInOneCall(): void
    {
        $this->articles->method('findByIds')->willReturn([$this->first]);
        $this->reads->method('findReadArticleIdsForUser')->willReturn([]);
        $this->bookmarks->method('getBookmarkedArticleIds')->willReturn([]);
        $this->reads->expects(self::once())->method('save');
        $this->bookmarks->expects(self::once())->method('save');

        $this->marker->editTag($this->user, $this->edit('i=1&a=' . self::READ . '&a=' . self::STARRED));
    }

    public function testNothingIsLookedUpWhenNoStateChanges(): void
    {
        $this->articles->expects(self::never())->method('findByIds');

        $this->marker->editTag($this->user, $this->edit('i=1&a=user/-/label/Tech'));
        $this->marker->editTag($this->user, $this->edit('a=' . self::READ));
    }

    public function testLongListsAreReadInBatches(): void
    {
        $ids = range(1, GoogleReaderMarker::BATCH + 1);
        $calls = [];
        $this->articles->expects(self::exactly(2))->method('findByIds')->willReturnCallback(static function (array $batch) use (&$calls): array {
            $calls[] = $batch;

            return [];
        });
        $this->reads->expects(self::exactly(2))->method('flush');

        $this->marker->editTag($this->user, $this->edit('i=' . implode('&i=', $ids) . '&a=' . self::READ));

        self::assertSame([range(1, 1000), [1001]], $calls);
    }

    private function edit(string $form): EditTag
    {
        return EditTag::fromParameters(RawParameters::parse($form));
    }

    private function article(Source $source, int $id): Article
    {
        $article = new Article('Title ' . $id, 'https://example.com/' . $id, $source, new \DateTimeImmutable('2026-12-03'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }
}
