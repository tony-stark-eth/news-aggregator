<?php

declare(strict_types=1);

namespace App\Shared\Search\Service;

use App\Article\Entity\Article;

interface ArticleSearchServiceInterface
{
    public function index(Article $article): void;

    /**
     * Indexes several articles in one write to the search engine.
     *
     * @param iterable<Article> $articles
     */
    public function indexBatch(iterable $articles): void;

    public function remove(int $articleId): void;

    /**
     * Removes several articles in one write to the search engine.
     *
     * @param list<int> $articleIds
     */
    public function removeBatch(array $articleIds): void;

    /**
     * @return list<int> Article IDs matching the query
     */
    public function search(string $query, ?string $categorySlug = null, int $limit = 50): array;
}
