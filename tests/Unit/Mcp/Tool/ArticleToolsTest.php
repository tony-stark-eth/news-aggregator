<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Tool;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Chat\Tool\ArticleSearchToolInterface;
use App\Mcp\McpArticle;
use App\Mcp\McpCaller;
use App\Mcp\McpJson;
use App\Mcp\Tool\ArticleTools;
use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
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
use Symfony\Bundle\SecurityBundle\Security;

#[CoversClass(ArticleTools::class)]
#[UsesClass(McpArticle::class)]
#[UsesClass(McpCaller::class)]
#[UsesClass(McpJson::class)]
final class ArticleToolsTest extends TestCase
{
    private User $user;

    private Category $category;

    protected function setUp(): void
    {
        $this->user = new User('mcp@example.com', 'hashed');
        $this->category = new Category('Tech', 'tech', 1, '#000000');
    }

    public function testEveryToolNeedsATokenUser(): void
    {
        $tools = $this->tools(signedIn: false);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('An API token is required.');

        $tools->getArticle(1);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function limits(): iterable
    {
        yield 'below one' => [0, 1];
        yield 'one' => [1, 1];
        yield 'in range' => [12, 12];
        yield 'the maximum' => [ArticleTools::MAX_LIMIT, ArticleTools::MAX_LIMIT];
        yield 'above the maximum' => [ArticleTools::MAX_LIMIT + 1, ArticleTools::MAX_LIMIT];
    }

    #[DataProvider('limits')]
    public function testSearchKeepsItsOrderDropsMutedArticlesAndClampsTheLimit(int $limit, int $expected): void
    {
        $search = $this->createMock(ArticleSearchToolInterface::class);
        $search->expects(self::once())->method('search')->with('ai', 3, $expected)->willReturn([
            $this->hit(2, 'semantic'),
            $this->hit(9, 'keyword'),
            $this->hit(1, 'hybrid'),
        ]);
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        // 9 is muted: findByIds leaves it out
        $articles->expects(self::once())->method('findByIds')->with([2, 9, 1], $this->user)
            ->willReturn([$this->article(1), $this->article(2)]);

        $result = $this->decode($this->tools(search: $search, articles: $articles)->searchArticles('ai', 3, $limit));

        self::assertSame([2, 1], array_column($result, 'id'));
        self::assertSame(['semantic', 'hybrid'], array_column($result, 'match'));
        self::assertSame(McpArticle::brief($this->article(2)) + [
            'match' => 'semantic',
        ], $result[0]);
    }

    public function testSearchWithoutHitsIsAnEmptyList(): void
    {
        $search = $this->createStub(ArticleSearchToolInterface::class);
        $search->method('search')->willReturn([]);
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findByIds')->willReturn([]);

        self::assertSame('[]', $this->text($this->tools(search: $search, articles: $articles)->searchArticles('nothing')));
    }

    public function testLatestArticlesOfACategoryWithMuteRules(): void
    {
        $categories = $this->createMock(CategoryRepositoryInterface::class);
        $categories->expects(self::once())->method('findBySlug')->with('tech')->willReturn($this->category);
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findPaginated')
            ->with('tech', null, 1, 20, null, null, null, $this->user)
            ->willReturn([$this->article(4)]);

        $result = $this->decode($this->tools(articles: $articles, categories: $categories)->latestArticles(' tech '));

        self::assertSame([McpArticle::brief($this->article(4))], $result);
    }

    public function testLatestUnreadBookmarkedArticlesOfAllCategories(): void
    {
        $categories = $this->createMock(CategoryRepositoryInterface::class);
        $categories->expects(self::never())->method('findBySlug');
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findPaginated')
            ->with(null, $this->user, 1, ArticleTools::MAX_LIMIT, null, $this->user, null, $this->user)
            ->willReturn([]);

        self::assertSame('[]', $this->text($this->tools(articles: $articles, categories: $categories)->latestArticles('  ', true, true, 500)));
    }

    public function testAnUnknownCategoryListsTheKnownOnes(): void
    {
        $categories = $this->createStub(CategoryRepositoryInterface::class);
        $categories->method('findBySlug')->willReturn(null);
        $categories->method('findAllOrderedByWeight')->willReturn([$this->category, new Category('World', 'world', 2, '#000000')]);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('Unknown category "nope". Known categories: tech, world.');

        $this->tools(categories: $categories)->latestArticles('nope');
    }

    public function testGetArticleWithTheUserState(): void
    {
        $article = $this->article(5);
        $article->setContentText('Text.');
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findById')->with(5)->willReturn($article);
        $reads = $this->createMock(UserArticleReadRepositoryInterface::class);
        $reads->expects(self::once())->method('findByUserAndArticle')->with($this->user, $article)
            ->willReturn(new UserArticleRead($this->user, $article, new \DateTimeImmutable()));
        $bookmarks = $this->createMock(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->expects(self::once())->method('findByUserAndArticle')->with($this->user, $article)->willReturn(null);

        $result = $this->decode($this->tools(articles: $articles, reads: $reads, bookmarks: $bookmarks)->getArticle(5));

        self::assertSame(McpArticle::full($article, true, false), $result);
    }

    public function testABookmarkedUnreadArticle(): void
    {
        $article = $this->article(5);
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findById')->willReturn($article);
        $reads = $this->createStub(UserArticleReadRepositoryInterface::class);
        $reads->method('findByUserAndArticle')->willReturn(null);
        $bookmarks = $this->createStub(UserArticleBookmarkRepositoryInterface::class);
        $bookmarks->method('findByUserAndArticle')->willReturn(new UserArticleBookmark($this->user, $article, new \DateTimeImmutable()));

        $result = $this->decode($this->tools(articles: $articles, reads: $reads, bookmarks: $bookmarks)->getArticle(5));

        self::assertFalse($result['read']);
        self::assertTrue($result['bookmarked']);
    }

    public function testAMissingArticleIsAToolError(): void
    {
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findById')->willReturn(null);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('There is no article with id 42.');

        $this->tools(articles: $articles)->getArticle(42);
    }

    public function testTheJsonIsCompactAndKeepsSlashesAndUmlauts(): void
    {
        $article = $this->article(3);
        $article->setTitle('Über https://x.y/z');
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findPaginated')->willReturn([$article]);

        $text = $this->text($this->tools(articles: $articles)->latestArticles());

        self::assertStringStartsWith('[{"id":3,"title":"Über https://x.y/z",', $text);
    }

    private function tools(
        bool $signedIn = true,
        ?ArticleSearchToolInterface $search = null,
        ?ArticleRepositoryInterface $articles = null,
        ?CategoryRepositoryInterface $categories = null,
        ?UserArticleReadRepositoryInterface $reads = null,
        ?UserArticleBookmarkRepositoryInterface $bookmarks = null,
    ): ArticleTools {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($signedIn ? $this->user : null);

        return new ArticleTools(
            new McpCaller($security),
            $search ?? $this->createStub(ArticleSearchToolInterface::class),
            $articles ?? $this->createStub(ArticleRepositoryInterface::class),
            $categories ?? $this->createStub(CategoryRepositoryInterface::class),
            $reads ?? $this->createStub(UserArticleReadRepositoryInterface::class),
            $bookmarks ?? $this->createStub(UserArticleBookmarkRepositoryInterface::class),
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

    /**
     * @return array{id: int, title: string, summary: null, keywords: list<string>, publishedAt: null, url: string, score: float, searchSource: string}
     */
    private function hit(int $id, string $source): array
    {
        return [
            'id' => $id,
            'title' => '',
            'summary' => null,
            'keywords' => [],
            'publishedAt' => null,
            'url' => '',
            'score' => 1.0,
            'searchSource' => $source,
        ];
    }

    private function article(int $id): Article
    {
        $article = new Article('Title ' . $id, 'https://example.com/' . $id, new Source('Source', 'https://example.com/feed', $this->category, new \DateTimeImmutable()), new \DateTimeImmutable('2026-12-01T00:00:00+00:00'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }
}
