<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Service;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Service\DeduplicationService;
use App\Article\Service\SourceDuplicates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeduplicationService::class)]
#[UsesClass(SourceDuplicates::class)]
final class DeduplicationServiceTest extends TestCase
{
    public function testStoredUrlsAreDuplicatesWithoutLoadingTheSource(): void
    {
        $repository = $this->createMock(ArticleRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findExistingUrls')
            ->with(['https://example.com/a', 'https://example.com/b'])
            ->willReturn(['https://example.com/a']);
        $repository->expects(self::never())->method('findDuplicateKeysOfSource');

        $duplicates = new DeduplicationService($repository)->forSource(4, ['https://example.com/a', 'https://example.com/b']);

        self::assertTrue($duplicates->isDuplicate('https://example.com/a', 'Any title', null));
    }

    public function testLoadsTheSourcesNewestArticlesOnceOnFirstUse(): void
    {
        $repository = $this->createMock(ArticleRepositoryInterface::class);
        $repository->method('findExistingUrls')->willReturn([]);
        $repository->expects(self::once())
            ->method('findDuplicateKeysOfSource')
            ->with(4, 200)
            ->willReturn([[
                'title' => 'Parliament passes the budget',
                'fingerprint' => 'fp-1',
            ]]);

        $duplicates = new DeduplicationService($repository)->forSource(4, ['https://example.com/new']);

        self::assertTrue($duplicates->isDuplicate('https://example.com/new', 'Parliament passes the budget', null));
        self::assertTrue($duplicates->isDuplicate('https://example.com/other', 'Another headline', 'fp-1'));
        self::assertFalse($duplicates->isDuplicate('https://example.com/third', 'Chess final ends in a draw', 'fp-2'));
    }
}
