<?php

declare(strict_types=1);

namespace App\Article\Service;

use App\Article\Repository\ArticleRepositoryInterface;

final readonly class DeduplicationService implements DeduplicationServiceInterface
{
    public const int TITLE_LIMIT = 200;

    public function __construct(
        private ArticleRepositoryInterface $articleRepository,
    ) {
    }

    public function forSource(int $sourceId, array $urls): SourceDuplicates
    {
        return new SourceDuplicates(
            $this->articleRepository->findExistingUrls($urls),
            fn (): array => $this->articleRepository->findDuplicateKeysOfSource($sourceId, self::TITLE_LIMIT),
        );
    }
}
