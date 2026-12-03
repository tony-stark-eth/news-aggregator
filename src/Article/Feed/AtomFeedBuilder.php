<?php

declare(strict_types=1);

namespace App\Article\Feed;

use App\Article\Entity\Article;
use App\Shared\Entity\Category;
use App\Shared\Feed\AtomDocument;

/**
 * Turns articles into an Atom 1.0 document (RFC 4287) with the same content as JsonFeedBuilder: the summary, the
 * category and keywords as atom:category, and source, score and sentiment in the `na:` extension namespace.
 */
final class AtomFeedBuilder
{
    /**
     * @param list<Article> $articles
     */
    public function build(array $articles, string $title, string $homePageUrl, string $feedUrl, \DateTimeImmutable $now): string
    {
        $updates = array_map(self::updated(...), $articles);
        $atom = AtomDocument::create($title, $homePageUrl, $feedUrl, $updates === [] ? $now : max($updates));
        foreach ($articles as $article) {
            $this->entry($atom, $article);
        }

        return $atom->toXml();
    }

    /**
     * An article changes after the fetch when the AI enrichment rewrites summary and keywords.
     */
    public static function updated(Article $article): \DateTimeImmutable
    {
        return max($article->getEnrichedAt() ?? $article->getFetchedAt(), $article->getPublishedAt() ?? $article->getFetchedAt());
    }

    private function entry(AtomDocument $atom, Article $article): void
    {
        $entry = $atom->entry('article', (int) $article->getId());
        $summary = $article->getSummary() ?? '';

        $atom->text($entry, 'title', $article->getTitle())->setAttribute('type', 'text');
        $atom->link($entry, 'alternate', $article->getUrl());
        $atom->date($entry, 'published', $article->getPublishedAt() ?? $article->getFetchedAt());
        $atom->date($entry, 'updated', self::updated($article));
        $atom->text($atom->element($entry, 'author'), 'name', $article->getSource()->getName());
        $atom->text($entry, 'summary', $summary !== '' ? $summary : $article->getTitle())->setAttribute('type', 'text');

        $category = $article->getCategory();
        if ($category instanceof Category) {
            $atom->category($entry, $category->getSlug(), $category->getName());
        }

        foreach ($article->getKeywords() ?? [] as $keyword) {
            $atom->category($entry, $keyword);
        }

        $atom->extension($entry, 'source', $article->getSource()->getName());
        $score = $article->getScore();
        if ($score !== null) {
            $atom->extension($entry, 'score', (string) round($score, 3));
        }

        $sentiment = $article->getSentimentScore();
        if ($sentiment !== null) {
            $atom->extension($entry, 'sentiment', (string) round($sentiment, 2));
        }
    }
}
