<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Chat\Tool\ArticleSearchToolInterface;
use App\Mcp\McpArticle;
use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\ToolAnnotations;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Read tools of the MCP server (package 13 step 1): the token user's view of the articles. Lists leave out what the
 * user's mute rules hide, like the feeds; nothing here changes read state.
 */
final readonly class ArticleTools
{
    public const int MAX_LIMIT = 50;

    public function __construct(
        private Security $security,
        private ArticleSearchToolInterface $search,
        private ArticleRepositoryInterface $articleRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private UserArticleReadRepositoryInterface $readRepository,
        private UserArticleBookmarkRepositoryInterface $bookmarkRepository,
    ) {
    }

    #[McpTool(
        name: 'search_articles',
        title: 'Search articles',
        description: 'Searches the user\'s articles by meaning and keywords (hybrid search), best match first. Use it for topics, people, events. Returns id, title, source, category, published, url, summary, keywords, sentiment (-1 to 1) and how each was found.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function searchArticles(
        #[Schema(description: 'What to look for, in any language.', minLength: 1)]
        string $query,
        #[Schema(description: 'Only articles of the last N days.', minimum: 1)]
        ?int $days = null,
        #[Schema(description: 'Number of articles.', minimum: 1, maximum: self::MAX_LIMIT)]
        int $limit = 10,
    ): TextContent {
        $user = $this->user();
        $results = $this->search->search($query, $days, $this->clamp($limit));
        $visible = [];
        foreach ($this->articleRepository->findByIds(array_column($results, 'id'), $user) as $article) {
            $visible[(int) $article->getId()] = $article;
        }

        $articles = [];
        foreach ($results as $result) {
            if (isset($visible[$result['id']])) {
                $articles[] = [
                    ...McpArticle::brief($visible[$result['id']]),
                    'match' => $result['searchSource'],
                ];
            }
        }

        return $this->json($articles);
    }

    #[McpTool(
        name: 'latest_articles',
        title: 'Latest articles',
        description: 'The user\'s newest articles in the order of their feed, optionally of one category, unread only or bookmarked only. Returns id, title, source, category, published, url, summary, keywords and sentiment (-1 to 1).',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function latestArticles(
        #[Schema(description: 'Category slug, e.g. "tech"; an unknown slug lists the known ones.')]
        ?string $category = null,
        #[Schema(description: 'Only articles the user has not read.')]
        bool $unreadOnly = false,
        #[Schema(description: 'Only articles the user has bookmarked.')]
        bool $bookmarkedOnly = false,
        #[Schema(description: 'Number of articles.', minimum: 1, maximum: self::MAX_LIMIT)]
        int $limit = 20,
    ): TextContent {
        $user = $this->user();
        $slug = $category === null || trim($category) === '' ? null : $this->category(trim($category))->getSlug();

        $articles = $this->articleRepository->findPaginated(
            $slug,
            $unreadOnly ? $user : null,
            1,
            $this->clamp($limit),
            bookmarkedForUser: $bookmarkedOnly ? $user : null,
            mutedFor: $user,
        );

        return $this->json(array_map(McpArticle::brief(...), $articles));
    }

    #[McpTool(
        name: 'get_article',
        title: 'Read an article',
        description: 'One article with its text (the full text when the app fetched it, else the feed\'s text), whether the user has read or bookmarked it. Does not mark it read.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function getArticle(
        #[Schema(description: 'The id from search_articles or latest_articles.', minimum: 1)]
        int $id,
    ): TextContent {
        $user = $this->user();
        $article = $this->articleRepository->findById($id);
        if (! $article instanceof Article) {
            throw new ToolCallException(\sprintf('There is no article with id %d.', $id));
        }

        return $this->json(McpArticle::full(
            $article,
            $this->readRepository->findByUserAndArticle($user, $article) instanceof UserArticleRead,
            $this->bookmarkRepository->findByUserAndArticle($user, $article) instanceof UserArticleBookmark,
        ));
    }

    private function user(): User
    {
        $user = $this->security->getUser();
        if (! $user instanceof User) {
            throw new ToolCallException('An API token is required.');
        }

        return $user;
    }

    private function category(string $slug): Category
    {
        $category = $this->categoryRepository->findBySlug($slug);
        if ($category instanceof Category) {
            return $category;
        }

        $known = array_map(static fn (Category $known): string => $known->getSlug(), $this->categoryRepository->findAllOrderedByWeight());

        throw new ToolCallException(\sprintf('Unknown category "%s". Known categories: %s.', $slug, implode(', ', $known)));
    }

    private function clamp(int $limit): int
    {
        return max(1, min(self::MAX_LIMIT, $limit));
    }

    private function json(mixed $data): TextContent
    {
        return new TextContent(json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
