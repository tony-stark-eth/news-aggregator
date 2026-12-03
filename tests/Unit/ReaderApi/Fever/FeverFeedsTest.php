<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Fever;

use App\ReaderApi\Fever\FeverFeeds;
use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FeverFeeds::class)]
final class FeverFeedsTest extends TestCase
{
    private FeverFeeds $feeds;

    protected function setUp(): void
    {
        $tech = $this->category(5, 'Tech');
        $sport = $this->category(2, 'Sport');
        $heise = $this->source(11, 'heise', $tech);
        $heise->setSiteUrl('https://heise.example');
        $heise->recordSuccess(new \DateTimeImmutable('2026-12-03 09:00:00+00:00'));
        $kicker = $this->source(4, 'Kicker', $sport);
        $ars = $this->source(13, 'Ars', $tech);

        $categories = $this->createStub(CategoryRepositoryInterface::class);
        $categories->method('findAllOrderedByWeight')->willReturn([$tech, $sport]);
        $sources = $this->createStub(SourceRepositoryInterface::class);
        $sources->method('findAll')->willReturn([$kicker, $heise, $ars]);

        $this->feeds = new FeverFeeds($categories, $sources);
    }

    public function testGroupsAreTheCategories(): void
    {
        self::assertSame([[
            'id' => 5,
            'title' => 'Tech',
        ], [
            'id' => 2,
            'title' => 'Sport',
        ]], $this->feeds->groups());
    }

    public function testFeedsAreTheSourcesByName(): void
    {
        self::assertSame([[
            'id' => 13,
            'favicon_id' => 0,
            'title' => 'Ars',
            'url' => 'https://example.com/13.xml',
            'site_url' => '',
            'is_spark' => 0,
            'last_updated_on_time' => 0,
        ], [
            'id' => 11,
            'favicon_id' => 0,
            'title' => 'heise',
            'url' => 'https://example.com/11.xml',
            'site_url' => 'https://heise.example',
            'is_spark' => 0,
            'last_updated_on_time' => 1796288400,
        ], [
            'id' => 4,
            'favicon_id' => 0,
            'title' => 'Kicker',
            'url' => 'https://example.com/4.xml',
            'site_url' => '',
            'is_spark' => 0,
            'last_updated_on_time' => 0,
        ]], $this->feeds->feeds());
    }

    public function testFeedsGroupsListTheSourcesOfEachCategory(): void
    {
        self::assertSame([[
            'group_id' => 2,
            'feed_ids' => '4',
        ], [
            'group_id' => 5,
            'feed_ids' => '11,13',
        ]], $this->feeds->feedsGroups());
    }

    private function category(int $id, string $name): Category
    {
        $category = new Category($name, strtolower($name), 1, '#000000');
        new \ReflectionProperty(Category::class, 'id')->setValue($category, $id);

        return $category;
    }

    private function source(int $id, string $name, Category $category): Source
    {
        $source = new Source($name, 'https://example.com/' . $id . '.xml', $category, new \DateTimeImmutable('2026-12-01'));
        new \ReflectionProperty(Source::class, 'id')->setValue($source, $id);

        return $source;
    }
}
