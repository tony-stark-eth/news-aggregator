<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Search\Service;

use App\Article\Entity\Article;
use App\Shared\Entity\Category;
use App\Shared\Search\Service\SealArticleSearchService;
use App\Source\Entity\Source;
use CmsIg\Seal\EngineInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SealArticleSearchService::class)]
final class SealArticleSearchServiceTest extends TestCase
{
    private const string FETCHED_AT = '2026-03-01T10:00:00+00:00';

    public function testIndexSavesDocumentWithAllFields(): void
    {
        $article = $this->createArticle(7);
        $article->setContentText('Full text');
        $article->setSummary('Summary');
        $article->setKeywords(['Alpha', '', 'Beta', 'Alpha']);
        $article->setScore(0.75);
        $article->setCategory(new Category('Tech', 'tech', 10, '#3B82F6'));
        $article->setTranslations([
            'de' => [
                'title' => 'Titel',
                'summary' => 'Zusammenfassung',
            ],
            'fr' => [
                'title' => 'Title',
                'summary' => null,
            ],
        ]);

        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::once())
            ->method('saveDocument')
            ->with('articles', [
                'id' => '7',
                'title' => 'Title | Titel',
                'contentText' => 'Full text',
                'summary' => 'Summary | Zusammenfassung',
                'sourceName' => 'Test Source',
                'categorySlug' => 'tech',
                'keywords' => 'Alpha, Beta',
                'score' => 0.75,
                'fetchedAt' => self::FETCHED_AT,
            ]);
        $engine->expects(self::never())->method('bulk');

        new SealArticleSearchService($engine)->index($article);
    }

    public function testIndexUsesDefaultsForMissingOptionalFields(): void
    {
        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::once())
            ->method('saveDocument')
            ->with('articles', [
                'id' => '3',
                'title' => 'Title',
                'contentText' => '',
                'summary' => '',
                'sourceName' => 'Test Source',
                'categorySlug' => '',
                'keywords' => '',
                'score' => 0.0,
                'fetchedAt' => self::FETCHED_AT,
            ]);

        new SealArticleSearchService($engine)->index($this->createArticle(3));
    }

    public function testIndexDropsEmptyTitlesAndDuplicateSummaries(): void
    {
        $article = $this->createArticle(5);
        $article->setSummary('Same');
        $article->setTranslations([
            'de' => [
                'title' => '',
                'summary' => 'Same',
            ],
        ]);

        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::once())
            ->method('saveDocument')
            ->with('articles', self::callback(
                static fn (array $document): bool => $document['title'] === 'Title' && $document['summary'] === 'Same',
            ));

        new SealArticleSearchService($engine)->index($article);
    }

    public function testIndexSkipsArticleWithoutId(): void
    {
        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::never())->method('saveDocument');

        new SealArticleSearchService($engine)->index($this->createArticle(null));
    }

    public function testIndexBatchSendsAllDocumentsInOneBulkCall(): void
    {
        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::never())->method('saveDocument');
        $engine->expects(self::once())
            ->method('bulk')
            ->with(
                'articles',
                self::callback(static fn (array $documents): bool => array_is_list($documents)
                    && array_column($documents, 'id') === ['1', '2', '4']
                    && array_column($documents, 'title') === ['Title', 'Title', 'Title']
                    && array_column($documents, 'fetchedAt') === [self::FETCHED_AT, self::FETCHED_AT, self::FETCHED_AT]),
                [],
                3,
            );

        new SealArticleSearchService($engine)->indexBatch([
            $this->createArticle(1),
            $this->createArticle(2),
            $this->createArticle(null),
            $this->createArticle(4),
        ]);
    }

    public function testIndexBatchAcceptsAnyIterable(): void
    {
        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::once())
            ->method('bulk')
            ->with('articles', self::countOf(2), [], 2);

        new SealArticleSearchService($engine)->indexBatch(new \ArrayIterator([
            $this->createArticle(1),
            $this->createArticle(2),
        ]));
    }

    public function testIndexBatchDoesNothingWithoutIndexableArticles(): void
    {
        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::never())->method('bulk');

        $service = new SealArticleSearchService($engine);
        $service->indexBatch([]);
        $service->indexBatch([$this->createArticle(null)]);
    }

    public function testRemoveDeletesDocumentByStringId(): void
    {
        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::once())
            ->method('deleteDocument')
            ->with('articles', '42');

        new SealArticleSearchService($engine)->remove(42);
    }

    public function testRemoveBatchDeletesAllIdsInOneBulkCall(): void
    {
        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::once())
            ->method('bulk')
            ->with('articles', [], self::identicalTo(['3', '7', '9']), 3);

        new SealArticleSearchService($engine)->removeBatch([3, 7, 9]);
    }

    public function testRemoveBatchDoesNothingWithoutIds(): void
    {
        $engine = $this->createMock(EngineInterface::class);
        $engine->expects(self::never())->method('bulk');

        new SealArticleSearchService($engine)->removeBatch([]);
    }

    private function createArticle(?int $id): Article
    {
        $category = new Category('News', 'news', 10, '#3B82F6');
        $source = new Source('Test Source', 'https://example.com/feed', $category, new \DateTimeImmutable(self::FETCHED_AT));
        $article = new Article('Title', 'https://example.com/' . ($id ?? 0), $source, new \DateTimeImmutable(self::FETCHED_AT));

        if ($id !== null) {
            new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);
        }

        return $article;
    }
}
