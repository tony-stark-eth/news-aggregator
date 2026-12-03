<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;

/**
 * Fever groups (categories), feeds (sources) and which feeds sit in which group (a source's category).
 */
final readonly class FeverFeeds
{
    public function __construct(
        private CategoryRepositoryInterface $categoryRepository,
        private SourceRepositoryInterface $sourceRepository,
    ) {
    }

    /**
     * @return list<array{id: int, title: string}>
     */
    public function groups(): array
    {
        return array_map(static fn (Category $category): array => [
            'id' => (int) $category->getId(),
            'title' => $category->getName(),
        ], $this->categoryRepository->findAllOrderedByWeight());
    }

    /**
     * @return list<array{id: int, favicon_id: int, title: string, url: string, site_url: string, is_spark: int, last_updated_on_time: int}>
     */
    public function feeds(): array
    {
        return array_map(static fn (Source $source): array => [
            'id' => (int) $source->getId(),
            'favicon_id' => 0,
            'title' => $source->getName(),
            'url' => $source->getFeedUrl(),
            'site_url' => $source->getSiteUrl() ?? '',
            'is_spark' => 0,
            'last_updated_on_time' => (int) $source->getLastFetchedAt()?->getTimestamp(),
        ], $this->sources());
    }

    /**
     * @return list<array{group_id: int, feed_ids: string}>
     */
    public function feedsGroups(): array
    {
        $groups = [];
        foreach ($this->sources() as $source) {
            $groups[(int) $source->getCategory()->getId()][] = (int) $source->getId();
        }

        ksort($groups);
        $feedsGroups = [];
        foreach ($groups as $groupId => $feedIds) {
            sort($feedIds);
            $feedsGroups[] = [
                'group_id' => $groupId,
                'feed_ids' => implode(',', $feedIds),
            ];
        }

        return $feedsGroups;
    }

    /**
     * @return list<Source> by name
     */
    private function sources(): array
    {
        $sources = $this->sourceRepository->findAll();
        usort($sources, static fn (Source $a, Source $b): int => strcasecmp($a->getName(), $b->getName()));

        return $sources;
    }
}
