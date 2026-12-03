<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Fever;

use App\Article\Repository\ArticleRepositoryInterface;
use App\ReaderApi\Fever\FeverApi;
use App\ReaderApi\Fever\FeverCall;
use App\ReaderApi\Fever\FeverFeeds;
use App\ReaderApi\Fever\FeverItemHtml;
use App\ReaderApi\Fever\FeverItems;
use App\ReaderApi\Fever\FeverMark;
use App\ReaderApi\Fever\FeverMarker;
use App\ReaderApi\Repository\ReaderArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\User;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

#[CoversClass(FeverApi::class)]
final class FeverApiTest extends TestCase
{
    private const int NOW = 1796288400;

    private ReaderArticleRepositoryInterface&MockObject $reader;

    private SourceRepositoryInterface&Stub $sources;

    private User $user;

    private FeverApi $api;

    protected function setUp(): void
    {
        $this->reader = $this->createMock(ReaderArticleRepositoryInterface::class);
        $this->sources = $this->createStub(SourceRepositoryInterface::class);
        $categories = $this->createStub(CategoryRepositoryInterface::class);
        $category = new Category('Tech', 'tech', 1, '#000000');
        new \ReflectionProperty(Category::class, 'id')->setValue($category, 2);
        $source = new Source('Feed', 'https://example.com/feed.xml', $category, new \DateTimeImmutable('2026-12-01'));
        new \ReflectionProperty(Source::class, 'id')->setValue($source, 5);
        $categories->method('findAllOrderedByWeight')->willReturn([$category]);
        $this->sources->method('findAll')->willReturn([$source]);
        $this->user = new User('reader@example.com', 'x');
        $clock = new MockClock(new \DateTimeImmutable('@' . self::NOW));
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $reads = $this->createStub(UserArticleReadRepositoryInterface::class);
        $bookmarks = $this->createStub(UserArticleBookmarkRepositoryInterface::class);

        $this->api = new FeverApi(
            new FeverFeeds($categories, $this->sources),
            new FeverItems($this->reader, $articles, $reads, $bookmarks, new FeverItemHtml(new HtmlSanitizer(new HtmlSanitizerConfig()))),
            new FeverMarker($articles, $this->reader, $reads, $bookmarks, $clock),
            $this->sources,
            $clock,
        );
    }

    public function testAPlainCallOnlyConfirmsTheSignIn(): void
    {
        $this->reader->expects(self::never())->method('findUnreadIds');

        self::assertSame([
            'api_version' => 3,
            'auth' => 1,
            'last_refreshed_on_time' => self::NOW,
        ], $this->api->answer($this->user, new FeverCall()));
    }

    public function testTheLastRefreshIsTheNewestSourceFetch(): void
    {
        $this->sources->method('findMostRecentFetchedAt')->willReturn(new \DateTimeImmutable('@' . (self::NOW - 600)));
        $this->reader->expects(self::never())->method('findSavedIds');

        self::assertSame(self::NOW - 600, $this->api->answer($this->user, new FeverCall())['last_refreshed_on_time']);
    }

    public function testGroupsComeWithFeedsGroups(): void
    {
        $this->reader->expects(self::never())->method('countVisible');

        $answer = $this->api->answer($this->user, new FeverCall(['groups']));

        self::assertSame(['api_version', 'auth', 'last_refreshed_on_time', 'groups', 'feeds_groups'], array_keys($answer));
        self::assertSame([[
            'id' => 2,
            'title' => 'Tech',
        ]], $answer['groups']);
        self::assertSame([[
            'group_id' => 2,
            'feed_ids' => '5',
        ]], $answer['feeds_groups']);
    }

    public function testFeedsComeWithFeedsGroups(): void
    {
        $this->reader->expects(self::never())->method('countVisible');

        $answer = $this->api->answer($this->user, new FeverCall(['feeds']));

        self::assertSame(['api_version', 'auth', 'last_refreshed_on_time', 'feeds', 'feeds_groups'], array_keys($answer));
        self::assertIsArray($answer['feeds']);
        self::assertSame([5], array_column($answer['feeds'], 'id'));
    }

    public function testEverythingInOneCall(): void
    {
        $this->reader->expects(self::once())->method('findBefore')->willReturn([]);
        $this->reader->expects(self::once())->method('countVisible')->with($this->user)->willReturn(0);
        $this->reader->expects(self::once())->method('findUnreadIds')->with($this->user)->willReturn([3, 4]);
        $this->reader->expects(self::once())->method('findSavedIds')->with($this->user)->willReturn([4]);

        $answer = $this->api->answer($this->user, new FeverCall(FeverCall::FLAGS));

        self::assertSame(
            ['api_version', 'auth', 'last_refreshed_on_time', 'groups', 'feeds', 'feeds_groups', 'favicons', 'links', 'items', 'total_items', 'unread_item_ids', 'saved_item_ids'],
            array_keys($answer),
        );
        self::assertSame([], $answer['favicons']);
        self::assertSame([], $answer['links']);
        self::assertSame([], $answer['items']);
        self::assertSame('3,4', $answer['unread_item_ids']);
        self::assertSame('4', $answer['saved_item_ids']);
    }

    public function testAReadMarkAddsTheUnreadIds(): void
    {
        $this->reader->expects(self::once())->method('markReadBefore')->willReturn(2);
        $this->reader->expects(self::once())->method('findUnreadIds')->willReturn([9]);
        $this->reader->expects(self::never())->method('findSavedIds');

        $answer = $this->api->answer($this->user, new FeverCall(mark: new FeverMark('group', 'read', 0, self::NOW)));

        self::assertSame('9', $answer['unread_item_ids']);
        self::assertArrayNotHasKey('saved_item_ids', $answer);
    }

    public function testASaveMarkAddsTheSavedIds(): void
    {
        $this->reader->expects(self::never())->method('findUnreadIds');
        $this->reader->expects(self::once())->method('findSavedIds')->willReturn([]);

        // article 7 does not exist, so the marker names no list: the call asks for the saved ids itself
        $answer = $this->api->answer($this->user, new FeverCall(['saved_item_ids'], mark: new FeverMark('item', 'saved', 7)));

        self::assertSame('', $answer['saved_item_ids']);
        self::assertArrayNotHasKey('unread_item_ids', $answer);
    }
}
