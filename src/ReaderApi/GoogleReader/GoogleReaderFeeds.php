<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;

/**
 * `subscription/list` (sources by name, each in its category's label) and `tag/list` (starred, then every category
 * as a folder label, by weight like Fever's groups).
 */
final readonly class GoogleReaderFeeds
{
    public function __construct(
        private CategoryRepositoryInterface $categoryRepository,
        private SourceRepositoryInterface $sourceRepository,
    ) {
    }

    /**
     * @return array{subscriptions: list<array<string, mixed>>}
     */
    public function subscriptions(): array
    {
        $sources = $this->sourceRepository->findAll();
        usort($sources, static fn (Source $a, Source $b): int => strcasecmp($a->getName(), $b->getName()));

        return [
            'subscriptions' => array_map(static fn (Source $source): array => [
                'id' => StreamId::feed((int) $source->getId()),
                'title' => $source->getName(),
                'categories' => [[
                    'id' => StreamId::label($source->getCategory()->getName()),
                    'label' => $source->getCategory()->getName(),
                ]],
                'url' => $source->getFeedUrl(),
                'htmlUrl' => $source->getSiteUrl() ?? $source->getFeedUrl(),
                'iconUrl' => '',
            ], $sources),
        ];
    }

    /**
     * @return array{tags: list<array<string, string>>}
     */
    public function tags(): array
    {
        $labels = array_map(static fn (Category $category): array => [
            'id' => StreamId::label($category->getName()),
            'type' => 'folder',
        ], $this->categoryRepository->findAllOrderedByWeight());

        return [
            'tags' => [[
                'id' => StreamId::STARRED,
            ], ...$labels],
        ];
    }
}
