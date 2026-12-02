<?php

declare(strict_types=1);

namespace App\Source\Service;

use App\Source\Exception\NotAFeedException;
use App\Source\ValueObject\FeedPreview;
use App\Source\ValueObject\FeedUrl;
use Laminas\Feed\Reader\Reader;

final readonly class FeedValidationService implements FeedValidationServiceInterface
{
    public function __construct(
        private FeedFetcherServiceInterface $feedFetcher,
        private FeedParserServiceInterface $feedParser,
        private FeedLanguageDetectorInterface $languageDetector,
        private FeedContentAnalyzerServiceInterface $contentAnalyzer,
    ) {
    }

    public function validate(string $url): FeedPreview
    {
        $feedUrl = new FeedUrl($url);

        $rawContent = $this->feedFetcher->fetch($feedUrl->value);
        try {
            $items = $this->feedParser->parse($rawContent);
        } catch (\Throwable $e) {
            throw NotAFeedException::fromUrl($feedUrl->value, $e);
        }

        $title = $this->extractTitle($rawContent);
        $detectedLanguage = $this->languageDetector->detect($rawContent);
        $hasFullContent = $this->contentAnalyzer->hasFullContent($items);

        return new FeedPreview(
            title: $title,
            itemCount: $items->count(),
            detectedLanguage: $detectedLanguage,
            feedUrl: $feedUrl,
            hasFullContent: $hasFullContent,
        );
    }

    private function extractTitle(string $rawContent): string
    {
        try {
            $feed = Reader::importString($rawContent);

            return $feed->getTitle() ?? 'Unknown Feed';
        } catch (\Exception) {
            return 'Unknown Feed';
        }
    }
}
