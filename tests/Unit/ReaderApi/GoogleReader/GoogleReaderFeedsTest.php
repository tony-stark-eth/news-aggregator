<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleReaderFeeds;
use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GoogleReaderFeeds::class)]
final class GoogleReaderFeedsTest extends TestCase
{
    public function testSubscriptionsAreSortedByNameWithTheirCategoryLabel(): void
    {
        $tech = new Category('Tech', 'tech', 1, '#000000');
        $sport = new Category('Sport', 'sport', 2, '#000000');
        $zeta = $this->source(3, 'zeta Feed', $tech, 'https://zeta.example');
        $alpha = $this->source(5, 'Alpha Feed', $sport, null);
        $sources = $this->createStub(SourceRepositoryInterface::class);
        $sources->method('findAll')->willReturn([$zeta, $alpha]);

        self::assertSame([
            'subscriptions' => [
                [
                    'id' => 'feed/5',
                    'title' => 'Alpha Feed',
                    'categories' => [[
                        'id' => 'user/-/label/Sport',
                        'label' => 'Sport',
                    ]],
                    'url' => 'https://example.com/5.xml',
                    'htmlUrl' => 'https://example.com/5.xml',
                    'iconUrl' => '',
                ],
                [
                    'id' => 'feed/3',
                    'title' => 'zeta Feed',
                    'categories' => [[
                        'id' => 'user/-/label/Tech',
                        'label' => 'Tech',
                    ]],
                    'url' => 'https://example.com/3.xml',
                    'htmlUrl' => 'https://zeta.example',
                    'iconUrl' => '',
                ],
            ],
        ], new GoogleReaderFeeds($this->createStub(CategoryRepositoryInterface::class), $sources)->subscriptions());
    }

    public function testTagsAreStarredThenEveryCategoryAsAFolder(): void
    {
        $categories = $this->createStub(CategoryRepositoryInterface::class);
        $categories->method('findAllOrderedByWeight')->willReturn([new Category('Tech', 'tech', 1, '#000000'), new Category('Sport', 'sport', 2, '#000000')]);

        self::assertSame([
            'tags' => [
                [
                    'id' => 'user/-/state/com.google/starred',
                ],
                [
                    'id' => 'user/-/label/Tech',
                    'type' => 'folder',
                ],
                [
                    'id' => 'user/-/label/Sport',
                    'type' => 'folder',
                ],
            ],
        ], new GoogleReaderFeeds($categories, $this->createStub(SourceRepositoryInterface::class))->tags());
    }

    private function source(int $id, string $name, Category $category, ?string $siteUrl): Source
    {
        $source = new Source($name, 'https://example.com/' . $id . '.xml', $category, new \DateTimeImmutable('2026-12-01'));
        $source->setSiteUrl($siteUrl);
        new \ReflectionProperty(Source::class, 'id')->setValue($source, $id);

        return $source;
    }
}
