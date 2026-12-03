<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\Article\Entity\Article;
use App\ReaderApi\GoogleReader\GoogleReaderItem;
use App\ReaderApi\GoogleReader\GoogleReaderItems;
use App\ReaderApi\ItemHtml;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

#[CoversClass(GoogleReaderItems::class)]
final class GoogleReaderItemsTest extends TestCase
{
    public function testEachItemGetsTheUsersStateInTheGivenOrder(): void
    {
        $user = new User('reader@example.com', 'x');
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->expects(self::once())->method('findReadArticleIdsForUser')->with($user, [9, 4, 6])->willReturn([
            4 => true,
            6 => true,
        ]);
        $bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->expects(self::once())->method('getBookmarkedArticleIds')->with($user, [9, 4, 6])->willReturn([
            9 => true,
            6 => true,
        ]);
        $items = new GoogleReaderItems($reads, $bookmarks, new GoogleReaderItem(new ItemHtml(new HtmlSanitizer(new HtmlSanitizerConfig()))));

        $built = $items->build($user, [$this->article(9), $this->article(4), $this->article(6)]);

        self::assertSame([
            'tag:google.com,2005:reader/item/0000000000000009',
            'tag:google.com,2005:reader/item/0000000000000004',
            'tag:google.com,2005:reader/item/0000000000000006',
        ], array_column($built, 'id'));
        self::assertSame([
            ['user/-/state/com.google/reading-list', 'user/-/label/Tech', 'user/-/state/com.google/starred'],
            ['user/-/state/com.google/reading-list', 'user/-/label/Tech', 'user/-/state/com.google/read'],
            ['user/-/state/com.google/reading-list', 'user/-/label/Tech', 'user/-/state/com.google/read', 'user/-/state/com.google/starred'],
        ], array_column($built, 'categories'));
    }

    private function article(int $id): Article
    {
        $source = new Source('Feed', 'https://example.com/feed.xml', new Category('Tech', 'tech', 1, '#000000'), new \DateTimeImmutable('2026-12-01'));
        $article = new Article('Title', 'https://example.com/a/' . $id, $source, new \DateTimeImmutable('2026-12-03'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }
}
