<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Fever;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\ReaderApi\Fever\FeverCall;
use App\ReaderApi\Fever\FeverItemHtml;
use App\ReaderApi\Fever\FeverItems;
use App\ReaderApi\Repository\ReaderArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

#[CoversClass(FeverItems::class)]
final class FeverItemsTest extends TestCase
{
    private ReaderArticleRepositoryInterface&MockObject $reader;

    private ArticleRepositoryInterface&Stub $articles;

    private UserArticleReadRepositoryInterface&Stub $reads;

    private UserArticleBookmarkRepositoryInterface&Stub $bookmarks;

    private User $user;

    private Source $source;

    private FeverItems $items;

    protected function setUp(): void
    {
        $this->reader = $this->createMock(ReaderArticleRepositoryInterface::class);
        $this->articles = $this->createStub(ArticleRepositoryInterface::class);
        $this->reads = $this->createStub(UserArticleReadRepositoryInterface::class);
        $this->bookmarks = $this->createStub(UserArticleBookmarkRepositoryInterface::class);
        $this->user = new User('reader@example.com', 'x');
        $this->source = new Source('Feed', 'https://example.com/feed.xml', new Category('Tech', 'tech', 1, '#000000'), new \DateTimeImmutable('2026-12-01'));
        new \ReflectionProperty(Source::class, 'id')->setValue($this->source, 8);
        $this->reader->method('countVisible')->willReturn(321);

        $this->items = new FeverItems(
            $this->reader,
            $this->articles,
            $this->reads,
            $this->bookmarks,
            new FeverItemHtml(new HtmlSanitizer(new HtmlSanitizerConfig()->allowSafeElements())),
        );
    }

    public function testWithoutPagingTheNewestFiftyComeWithTheirState(): void
    {
        $published = $this->article(7, '2026-12-03 08:00:00+00:00');
        $published->setPublishedAt(new \DateTimeImmutable('2026-12-02 10:00:00+00:00'));
        $published->setContentText('Text');
        $fetchedOnly = $this->article(5, '2026-12-03 09:00:00+00:00');
        $this->reader->expects(self::once())->method('findBefore')->with($this->user, 0, 50)->willReturn([$published, $fetchedOnly]);
        $this->reads->method('findReadArticleIdsForUser')->willReturnCallback(
            fn (User $user, array $ids): array => $user === $this->user && $ids === [7, 5] ? [
                5 => true,
            ] : [],
        );
        $this->bookmarks->method('getBookmarkedArticleIds')->willReturnCallback(
            fn (User $user, array $ids): array => $user === $this->user && $ids === [7, 5] ? [
                7 => true,
            ] : [],
        );

        self::assertSame([
            'items' => [[
                'id' => 7,
                'feed_id' => 8,
                'title' => 'Article 7',
                'author' => '',
                'html' => '<p>Text</p>',
                'url' => 'https://example.com/7',
                'is_saved' => 1,
                'is_read' => 0,
                'created_on_time' => 1796205600,
            ], [
                'id' => 5,
                'feed_id' => 8,
                'title' => 'Article 5',
                'author' => '',
                'html' => '',
                'url' => 'https://example.com/5',
                'is_saved' => 0,
                'is_read' => 1,
                'created_on_time' => 1796288400,
            ]],
            'total_items' => 321,
        ], $this->items->items($this->user, new FeverCall(['items'])));
    }

    public function testSinceIdAsksForLaterArticles(): void
    {
        $article = $this->article(13);
        $this->reader->expects(self::once())->method('findAfter')->with($this->user, 12, 50)->willReturn([$article]);
        $this->reader->expects(self::never())->method('findBefore');

        $items = $this->items->items($this->user, new FeverCall(['items'], sinceId: 12, maxId: 40, withIds: [1]));

        self::assertSame([13], array_column($items['items'], 'id'));
    }

    public function testASinceIdOfZeroStartsAtTheOldest(): void
    {
        $this->reader->expects(self::once())->method('findAfter')->with($this->user, 0, 50)->willReturn([]);

        self::assertSame([], $this->items->items($this->user, new FeverCall(['items'], sinceId: 0))['items']);
    }

    public function testMaxIdAsksForEarlierArticles(): void
    {
        $this->reader->expects(self::once())->method('findBefore')->with($this->user, 40, 50)->willReturn([$this->article(39)]);

        $items = $this->items->items($this->user, new FeverCall(['items'], maxId: 40, withIds: [1]));

        self::assertSame([39], array_column($items['items'], 'id'));
    }

    public function testWithIdsKeepsTheRequestedOrderAndSkipsMissingOrMutedOnes(): void
    {
        $this->reader->expects(self::never())->method('findBefore');
        $this->articles->method('findByIds')->willReturnCallback(
            fn (array $ids, ?User $mutedFor): array => $ids === [3, 9, 1] && $mutedFor === $this->user ? [$this->article(1), $this->article(3)] : [],
        );

        $items = $this->items->items($this->user, new FeverCall(['items'], withIds: [3, 9, 1]));

        self::assertSame([3, 1], array_column($items['items'], 'id'));
        self::assertSame([0, 1], array_keys($items['items']), 'a list, so the JSON has an array');
        self::assertSame(321, $items['total_items']);
    }

    public function testTheIdListsAreCommaSeparated(): void
    {
        $this->reader->expects(self::once())->method('findUnreadIds')->with($this->user)->willReturn([1, 2, 30]);
        $this->reader->expects(self::once())->method('findSavedIds')->with($this->user)->willReturn([4]);

        self::assertSame('1,2,30', $this->items->unreadIds($this->user));
        self::assertSame('4', $this->items->savedIds($this->user));
    }

    private function article(int $id, string $fetchedAt = '2026-12-03 09:00:00+00:00'): Article
    {
        $article = new Article('Article ' . $id, 'https://example.com/' . $id, $this->source, new \DateTimeImmutable($fetchedAt));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }
}
