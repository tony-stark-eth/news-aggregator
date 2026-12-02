<?php

declare(strict_types=1);

namespace App\Source\Service;

use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Dto\OpmlFeedPreviewDto;
use App\Source\Dto\OpmlImportPreviewDto;
use App\Source\Dto\OpmlImportResultDto;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use Psr\Clock\ClockInterface;

final readonly class OpmlImportService implements OpmlImportServiceInterface
{
    private const string DEFAULT_CATEGORY_COLOR = '#6B7280';

    private const int DEFAULT_CATEGORY_WEIGHT = 5;

    private const string DEFAULT_CATEGORY = 'Uncategorized';

    public function __construct(
        private SourceRepositoryInterface $sourceRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private ClockInterface $clock,
        private SourceFetchDispatcherInterface $fetchDispatcher,
    ) {
    }

    public function import(string $opmlContent): OpmlImportResultDto
    {
        $xml = $this->parseXml($opmlContent);
        $outlines = $this->extractOutlines($xml);

        $importedNames = [];
        $skippedNames = [];
        $imported = [];

        /** @var array<string, Category> $categoryCache */
        $categoryCache = [];

        /** @var array<string, true> $seen */
        $seen = [];

        foreach ($outlines as $outline) {
            $feedUrl = $outline['xmlUrl'];
            $name = $outline['name'];

            // A feed listed twice in the file is added once
            if (isset($seen[$feedUrl]) || $this->sourceRepository->findByFeedUrl($feedUrl) instanceof Source) {
                $skippedNames[] = $name;
                continue;
            }

            $seen[$feedUrl] = true;

            $category = $this->resolveCategory($outline['category'], $categoryCache);
            $source = new Source($name, $feedUrl, $category, $this->clock->now());

            if ($outline['htmlUrl'] !== null) {
                $source->setSiteUrl($outline['htmlUrl']);
            }

            $this->sourceRepository->save($source);
            $imported[] = $source;
            $importedNames[] = $name;
        }

        $this->sourceRepository->flush();
        $this->fetchDispatcher->dispatch($imported);

        return new OpmlImportResultDto(
            importedCount: \count($importedNames),
            skippedCount: \count($skippedNames),
            importedNames: $importedNames,
            skippedNames: $skippedNames,
        );
    }

    public function preview(string $opmlContent): OpmlImportPreviewDto
    {
        $outlines = $this->extractOutlines($this->parseXml($opmlContent));

        $feeds = [];
        $newCategories = [];
        /** @var array<string, true> $seen */
        $seen = [];
        /** @var array<string, true> $knownSlugs */
        $knownSlugs = [];

        foreach ($outlines as $outline) {
            $feedUrl = $outline['xmlUrl'];
            $category = $outline['category'] ?? self::DEFAULT_CATEGORY;

            $status = match (true) {
                isset($seen[$feedUrl]) => OpmlFeedPreviewDto::STATUS_REPEATED,
                $this->sourceRepository->findByFeedUrl($feedUrl) instanceof Source => OpmlFeedPreviewDto::STATUS_EXISTING,
                default => OpmlFeedPreviewDto::STATUS_NEW,
            };
            $seen[$feedUrl] = true;
            $feeds[] = new OpmlFeedPreviewDto($outline['name'], $feedUrl, $category, $status);

            // Only feeds that are added create their category
            $slug = $this->generateSlug($category);
            if ($status !== OpmlFeedPreviewDto::STATUS_NEW || isset($knownSlugs[$slug])) {
                continue;
            }

            $knownSlugs[$slug] = true;
            if (! $this->categoryRepository->findBySlug($slug) instanceof Category) {
                $newCategories[] = $category;
            }
        }

        return new OpmlImportPreviewDto($feeds, $newCategories);
    }

    private function parseXml(string $content): \SimpleXMLElement
    {
        $previousValue = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($content);

            if ($xml === false) {
                throw new \InvalidArgumentException('Invalid OPML: could not parse XML.');
            }

            return $xml;
        } finally {
            libxml_use_internal_errors($previousValue);
        }
    }

    /**
     * @return list<array{name: string, xmlUrl: string, htmlUrl: ?string, category: ?string}>
     */
    private function extractOutlines(\SimpleXMLElement $xml): array
    {
        $outlines = [];

        foreach ($xml->body->outline ?? [] as $topLevel) {
            $type = (string) ($topLevel['type'] ?? '');

            if (mb_strtolower($type) === 'rss' || isset($topLevel['xmlUrl'])) {
                $outlines[] = $this->buildOutlineData($topLevel, null);
                continue;
            }

            array_push($outlines, ...$this->extractCategoryChildren($topLevel));
        }

        return $outlines;
    }

    /**
     * @return list<array{name: string, xmlUrl: string, htmlUrl: ?string, category: ?string}>
     */
    private function extractCategoryChildren(\SimpleXMLElement $category): array
    {
        $categoryName = (string) ($category['text'] ?? $category['title'] ?? '');
        $children = [];

        foreach ($category->outline ?? [] as $child) {
            if (! isset($child['xmlUrl'])) {
                continue;
            }

            $children[] = $this->buildOutlineData($child, $categoryName !== '' ? $categoryName : null);
        }

        return $children;
    }

    /**
     * @return array{name: string, xmlUrl: string, htmlUrl: ?string, category: ?string}
     */
    private function buildOutlineData(\SimpleXMLElement $outline, ?string $category): array
    {
        $name = (string) ($outline['text'] ?? $outline['title'] ?? '');
        $xmlUrl = (string) $outline['xmlUrl'];

        if ($name === '') {
            $name = $xmlUrl;
        }

        $htmlUrl = isset($outline['htmlUrl']) ? (string) $outline['htmlUrl'] : null;

        if ($htmlUrl === '') {
            $htmlUrl = null;
        }

        return [
            'name' => $name,
            'xmlUrl' => $xmlUrl,
            'htmlUrl' => $htmlUrl,
            'category' => $category,
        ];
    }

    /**
     * @param array<string, Category> $cache
     */
    private function resolveCategory(?string $categoryName, array &$cache): Category
    {
        $name = $categoryName ?? self::DEFAULT_CATEGORY;

        return $this->getOrCreateCategory($name, $cache);
    }

    /**
     * @param array<string, Category> $cache
     */
    private function getOrCreateCategory(string $name, array &$cache): Category
    {
        $slug = $this->generateSlug($name);

        if (isset($cache[$slug])) {
            return $cache[$slug];
        }

        $existing = $this->categoryRepository->findBySlug($slug);

        if ($existing instanceof Category) {
            $cache[$slug] = $existing;

            return $existing;
        }

        $category = new Category($name, $slug, self::DEFAULT_CATEGORY_WEIGHT, self::DEFAULT_CATEGORY_COLOR);
        $this->categoryRepository->save($category, flush: true);
        $cache[$slug] = $category;

        return $category;
    }

    private function generateSlug(string $name): string
    {
        $slug = mb_strtolower($name);
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);

        return trim($slug, '-');
    }
}
