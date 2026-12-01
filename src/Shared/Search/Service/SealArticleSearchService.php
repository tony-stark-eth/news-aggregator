<?php

declare(strict_types=1);

namespace App\Shared\Search\Service;

use App\Article\Entity\Article;
use CmsIg\Seal\EngineInterface;
use CmsIg\Seal\Search\Condition\Condition;
use Symfony\Component\DependencyInjection\Attribute\Target;

final readonly class SealArticleSearchService implements ArticleSearchServiceInterface
{
    private const string INDEX = 'articles';

    public function __construct(
        #[Target('loupeEngine')]
        private EngineInterface $loupeEngine,
    ) {
    }

    public function index(Article $article): void
    {
        $document = $this->toDocument($article);
        if ($document === null) {
            return;
        }

        $this->loupeEngine->saveDocument(self::INDEX, $document);
    }

    public function indexBatch(iterable $articles): void
    {
        $documents = [];
        foreach ($articles as $article) {
            $document = $this->toDocument($article);
            if ($document !== null) {
                $documents[] = $document;
            }
        }

        if ($documents === []) {
            return;
        }

        $this->loupeEngine->bulk(self::INDEX, $documents, [], \count($documents));
    }

    public function remove(int $articleId): void
    {
        $this->loupeEngine->deleteDocument(self::INDEX, (string) $articleId);
    }

    public function removeBatch(array $articleIds): void
    {
        if ($articleIds === []) {
            return;
        }

        $identifiers = array_map(strval(...), $articleIds);

        $this->loupeEngine->bulk(self::INDEX, [], $identifiers, \count($identifiers));
    }

    /**
     * @return list<int>
     */
    public function search(string $query, ?string $categorySlug = null, int $limit = 50): array
    {
        $builder = $this->loupeEngine->createSearchBuilder(self::INDEX)
            ->addFilter(Condition::search($query))
            ->limit($limit);

        if ($categorySlug !== null && $categorySlug !== '') {
            $builder->addFilter(Condition::equal('categorySlug', $categorySlug));
        }

        $ids = [];
        foreach ($builder->getResult() as $document) {
            $rawId = $document['id'];
            if (\is_string($rawId) || \is_int($rawId)) {
                $ids[] = (int) $rawId;
            }
        }

        return $ids;
    }

    /**
     * @return array{id: string, title: string, contentText: string, summary: string, sourceName: string, categorySlug: string, keywords: string, score: float, fetchedAt: string}|null
     */
    private function toDocument(Article $article): ?array
    {
        $id = $article->getId();
        if ($id === null) {
            return null;
        }

        // Collect all translated text for multi-language search
        $allTitles = [$article->getTitle()];
        $allSummaries = [$article->getSummary() ?? ''];
        $allKeywords = $article->getKeywords() ?? [];

        $translations = $article->getTranslations();
        if ($translations !== null) {
            foreach ($translations as $translation) {
                $allTitles[] = $translation['title'];
                $allSummaries[] = $translation['summary'] ?? '';
            }
        }

        return [
            'id' => (string) $id,
            'title' => implode(' | ', array_unique(array_filter($allTitles, static fn (string $s): bool => $s !== ''))),
            'contentText' => $article->getContentText() ?? '',
            'summary' => implode(' | ', array_unique(array_filter($allSummaries, static fn (string $s): bool => $s !== ''))),
            'sourceName' => $article->getSource()->getName(),
            'categorySlug' => $article->getCategory()?->getSlug() ?? '',
            'keywords' => implode(', ', array_unique(array_filter($allKeywords, static fn (string $s): bool => $s !== ''))),
            'score' => $article->getScore() ?? 0.0,
            'fetchedAt' => $article->getFetchedAt()->format(\DateTimeInterface::ATOM),
        ];
    }
}
