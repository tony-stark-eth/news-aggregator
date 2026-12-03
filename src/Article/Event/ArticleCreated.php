<?php

declare(strict_types=1);

namespace App\Article\Event;

use App\Article\Entity\Article;

final readonly class ArticleCreated
{
    /**
     * @param bool $joinedStory the article joined a story with an earlier article when it was stored: the dashboard
     *                          updates that story instead of announcing a new article
     */
    public function __construct(
        public Article $article,
        public bool $joinedStory = false,
    ) {
    }
}
