<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

use App\Article\Entity\Article;

/**
 * The one prompt of a coverage comparison: each member with its id, source, report time, headline, summary and
 * keywords. Large stories send the first report of each source first, up to MAX_MEMBERS articles.
 */
final readonly class CoveragePrompt
{
    public const int MAX_MEMBERS = 12;

    public const int SUMMARY_LENGTH = 400;

    private const array LANGUAGES = [
        'en' => 'English',
        'de' => 'German',
        'fr' => 'French',
    ];

    private const string TEMPLATE = <<<'PROMPT'
These news articles from different sources report the same story. Compare how they cover it and return a JSON object
with exactly these fields:
- "overview": 2-3 sentences (at most 500 characters) on what the reports agree on and where they differ in facts,
  emphasis or tone.
- "sources": one entry per article, {"article_id": 123, "stresses": "...", "omits": "..."}, where "article_id" is the
  number after "Article" as a JSON number, "stresses" what this report emphasises that the others do not, and "omits"
  a fact that other reports give and this one leaves out. Each at most one short sentence (200 characters); use ""
  when there is nothing.

Use only what the articles say. Write in %s.

%s

Respond with ONLY the JSON object. No explanation, no markdown.
PROMPT;

    /**
     * The members to send: the first report of each source in report order, then the others, at most MAX_MEMBERS.
     *
     * @param list<Article> $members in report order
     *
     * @return list<Article>
     */
    public static function select(array $members): array
    {
        $first = [];
        $rest = [];
        foreach ($members as $article) {
            $sourceId = spl_object_id($article->getSource());
            if (isset($first[$sourceId])) {
                $rest[] = $article;
            } else {
                $first[$sourceId] = $article;
            }
        }

        return \array_slice([...$first, ...$rest], 0, self::MAX_MEMBERS);
    }

    /**
     * @param list<Article> $members
     */
    public static function build(array $members, string $language): string
    {
        return \sprintf(
            self::TEMPLATE,
            self::LANGUAGES[$language] ?? \sprintf('the language with the code "%s"', $language),
            implode("\n\n", array_map(self::article(...), $members)),
        );
    }

    private static function article(Article $article): string
    {
        $lines = [
            \sprintf('Article %d: %s, %s', (int) $article->getId(), $article->getSource()->getName(), ($article->getPublishedAt() ?? $article->getFetchedAt())->format('Y-m-d H:i')),
            'Headline: ' . $article->getTitle(),
        ];

        $summary = trim((string) ($article->getSummary() ?? $article->getContentText()));
        if ($summary !== '') {
            $lines[] = 'Summary: ' . mb_substr($summary, 0, self::SUMMARY_LENGTH);
        }

        $keywords = $article->getKeywords() ?? [];
        if ($keywords !== []) {
            $lines[] = 'Keywords: ' . implode(', ', $keywords);
        }

        return implode("\n", $lines);
    }
}
