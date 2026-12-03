<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\ReaderApi\GoogleReader\GoogleReaderItem;
use App\ReaderApi\GoogleReader\GoogleReaderItems;
use App\ReaderApi\GoogleReader\GoogleReaderStreams;
use App\ReaderApi\GoogleReader\StreamId;
use App\ReaderApi\GoogleReader\StreamQuery;
use App\ReaderApi\ItemHtml;
use App\ReaderApi\Repository\ReaderStreamRepositoryInterface;
use App\ReaderApi\ValueObject\ItemRef;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

#[CoversClass(GoogleReaderStreams::class)]
#[CoversClass(ItemRef::class)]
final class GoogleReaderStreamsTest extends TestCase
{
    private User $user;

    private Source $source;

    private GoogleReaderItems $items;

    protected function setUp(): void
    {
        $this->user = new User('reader@example.com', 'x');
        $this->source = new Source('Feed', 'https://example.com/feed.xml', new Category('Tech', 'tech', 1, '#000000'), new \DateTimeImmutable('2026-12-01'));
        $reads = $this->createStub(UserArticleReadRepositoryInterface::class);
        $reads->method('findReadArticleIdsForUser')->willReturn([]);
        $bookmarks = $this->createStub(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->method('getBookmarkedArticleIds')->willReturn([]);

        $this->items = new GoogleReaderItems($reads, $bookmarks, new GoogleReaderItem(new ItemHtml(new HtmlSanitizer(new HtmlSanitizerConfig()))));
    }

    public function testItemIdsComeAsDecimalWithTheFetchTimeAndAContinuationWhenThereAreMore(): void
    {
        $query = $this->query(2);
        $streamRepository = $this->createMock(ReaderStreamRepositoryInterface::class);
        $streamRepository->expects(self::once())->method('findItemRefs')->with($this->user, $query, 3)->willReturn([
            new ItemRef(255, new \DateTimeImmutable('2026-12-03 08:00:00+00:00')),
            new ItemRef(254, new \DateTimeImmutable('2026-12-03 07:00:00+00:00')),
            new ItemRef(250, new \DateTimeImmutable('2026-12-03 06:00:00+00:00')),
        ]);

        self::assertSame([
            'itemRefs' => [
                [
                    'id' => '255',
                    'directStreamIds' => [],
                    'timestampUsec' => '1796284800000000',
                ],
                [
                    'id' => '254',
                    'directStreamIds' => [],
                    'timestampUsec' => '1796281200000000',
                ],
            ],
            'continuation' => 'fe',
        ], $this->streams($streamRepository)->itemIds($this->user, $query));
    }

    public function testTheLastPageHasNoContinuation(): void
    {
        $streamRepository = $this->createStub(ReaderStreamRepositoryInterface::class);
        $streamRepository->method('findItemRefs')->willReturn([
            new ItemRef(5, new \DateTimeImmutable('2026-12-03 08:00:00+00:00')),
            new ItemRef(4, new \DateTimeImmutable('2026-12-03 08:00:00+00:00')),
        ]);

        $answer = $this->streams($streamRepository)->itemIds($this->user, $this->query(2));

        self::assertSame(['itemRefs'], array_keys($answer));
        self::assertCount(2, $this->list($answer, 'itemRefs'));
    }

    public function testAnEmptyStreamHasNoItemRefs(): void
    {
        $streamRepository = $this->createStub(ReaderStreamRepositoryInterface::class);
        $streamRepository->method('findItemRefs')->willReturn([]);

        self::assertSame([
            'itemRefs' => [],
        ], $this->streams($streamRepository)->itemIds($this->user, $this->query(20)));
    }

    public function testContentsNameTheStreamAndCarryItems(): void
    {
        $query = $this->query(1);
        $streamRepository = $this->createMock(ReaderStreamRepositoryInterface::class);
        $streamRepository->expects(self::once())->method('findArticles')->with($this->user, $query, 2)->willReturn([
            $this->article(300),
            $this->article(299),
        ]);

        $answer = $this->streams($streamRepository)->contents($this->user, $query, 'feed/1');

        self::assertSame('feed/1', $answer['id']);
        self::assertSame(1796299200, $answer['updated']);
        self::assertSame(['tag:google.com,2005:reader/item/000000000000012c'], array_column($this->list($answer, 'items'), 'id'));
        self::assertSame('12c', $answer['continuation']);
    }

    public function testContentsOfTheLastPageHaveNoContinuation(): void
    {
        $streamRepository = $this->createStub(ReaderStreamRepositoryInterface::class);
        $streamRepository->method('findArticles')->willReturn([$this->article(300)]);

        $answer = $this->streams($streamRepository)->contents($this->user, $this->query(1), 'feed/1');

        self::assertSame(['id', 'updated', 'items'], array_keys($answer));
    }

    public function testAnEmptyStreamHasNoContents(): void
    {
        $streamRepository = $this->createStub(ReaderStreamRepositoryInterface::class);
        $streamRepository->method('findArticles')->willReturn([]);

        $answer = $this->streams($streamRepository)->contents($this->user, $this->query(1), 'feed/1');

        self::assertSame(['id', 'updated', 'items'], array_keys($answer));
        self::assertSame([], $answer['items']);
    }

    public function testItemContentsFollowTheRequestedOrderAndSkipUnknownIds(): void
    {
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $articleRepository->expects(self::once())->method('findByIds')->with([255, 7, 9, 12], $this->user)->willReturn([
            $this->article(7),
            $this->article(255),
            $this->article(12),
        ]);

        $answer = $this->streams(articleRepository: $articleRepository)->itemContents($this->user, [
            'tag:google.com,2005:reader/item/00000000000000ff',
            '7',
            'nonsense',
            '0000000000000009',
            '255',
            '12',
        ]);

        self::assertSame(StreamId::READING_LIST, $answer['id']);
        self::assertSame(1796299200, $answer['updated']);
        self::assertSame([
            'tag:google.com,2005:reader/item/00000000000000ff',
            'tag:google.com,2005:reader/item/0000000000000007',
            'tag:google.com,2005:reader/item/000000000000000c',
        ], array_column($this->list($answer, 'items'), 'id'));
    }

    public function testItemContentsAskForAtMostAThousandIds(): void
    {
        $articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $articleRepository->expects(self::once())->method('findByIds')->with(self::callback(
            static fn (array $ids): bool => $ids === range(1, 1000),
        ), $this->user)->willReturn([]);

        $answer = $this->streams(articleRepository: $articleRepository)->itemContents($this->user, array_map(strval(...), range(1, 1001)));

        self::assertSame([], $answer['items']);
    }

    private function streams(?ReaderStreamRepositoryInterface $streamRepository = null, ?ArticleRepositoryInterface $articleRepository = null): GoogleReaderStreams
    {
        return new GoogleReaderStreams(
            $streamRepository ?? $this->createStub(ReaderStreamRepositoryInterface::class),
            $articleRepository ?? $this->createStub(ArticleRepositoryInterface::class),
            $this->items,
            new MockClock(new \DateTimeImmutable('2026-12-03 12:00:00+00:00')),
        );
    }

    private function query(int $count): StreamQuery
    {
        return new StreamQuery(StreamId::parse('feed/1') ?? throw new \LogicException(), $count);
    }

    private function article(int $id): Article
    {
        $article = new Article('Title ' . $id, 'https://example.com/a/' . $id, $this->source, new \DateTimeImmutable('2026-12-03 08:00:00+00:00'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @return list<array<string, mixed>>
     */
    private function list(array $answer, string $key): array
    {
        self::assertIsArray($answer[$key] ?? null);
        self::assertTrue(array_is_list($answer[$key]), 'a JSON array, not an object');
        /** @var list<array<string, mixed>> $list */
        $list = $answer[$key];

        return $list;
    }
}
