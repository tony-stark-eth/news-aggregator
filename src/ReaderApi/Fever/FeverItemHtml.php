<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use App\Article\Entity\Article;
use App\Shared\ValueObject\EnrichmentMethod;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * The `html` of a Fever item: the AI summary as a paragraph on top, then the full text as fetched (Readability's HTML),
 * else the feed's own content, else its plain text. All of it passes the sanitizer the reader view's full text passed,
 * because the feed's content is stored as the feed sent it.
 */
final readonly class FeverItemHtml
{
    public function __construct(
        #[Autowire(service: 'html_sanitizer.sanitizer.app.fulltext_sanitizer')]
        private HtmlSanitizerInterface $sanitizer,
    ) {
    }

    public function render(Article $article): string
    {
        return $this->sanitizer->sanitize($this->summary($article) . $this->body($article));
    }

    private function summary(Article $article): string
    {
        $summary = trim($article->getSummary() ?? '');
        if ($summary === '' || $article->getEnrichmentMethod() !== EnrichmentMethod::Ai) {
            return '';
        }

        return '<p><strong>AI summary:</strong> ' . htmlspecialchars($summary) . '</p><hr>';
    }

    private function body(Article $article): string
    {
        foreach ([$article->getContentFullHtml() ?? '', $article->getContentRaw() ?? ''] as $html) {
            if (trim($html) !== '') {
                return $html;
            }
        }

        $paragraphs = array_filter(array_map(trim(...), explode("\n", $article->getContentText() ?? '')), static fn (string $line): bool => $line !== '');

        return implode('', array_map(
            static fn (string $line): string => '<p>' . htmlspecialchars($line) . '</p>',
            $paragraphs,
        ));
    }
}
