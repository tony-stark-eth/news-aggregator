<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article\Repository;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepository;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(ArticleRepository::class)]
final class ArticleRepositoryEmbeddingTest extends KernelTestCase
{
    private const string CURRENT_MODEL = 'nvidia/nemotron-3.5-embed-1b:free';

    private const string OLD_MODEL = 'nvidia/llama-nemotron-embed-vl-1b-v2:free';

    private EntityManagerInterface $em;

    private ArticleRepositoryInterface $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = self::getContainer()->get(ArticleRepositoryInterface::class);
        $this->em->getConnection()->beginTransaction();
        // Other tests and dev data may share the table; start from an empty one inside the transaction
        $this->em->getConnection()->executeStatement('DELETE FROM article');
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testFindIdsNeedingEmbeddingReturnsMissingAndOutdatedNewestFirst(): void
    {
        [$missing, $current, $outdated] = $this->createArticles();

        $ids = $this->repository->findIdsNeedingEmbedding(self::CURRENT_MODEL, 10);

        self::assertSame([$outdated, $missing], $ids);
        self::assertNotContains($current, $ids);
    }

    public function testFindIdsNeedingEmbeddingRespectsLimit(): void
    {
        [, , $outdated] = $this->createArticles();

        self::assertSame([$outdated], $this->repository->findIdsNeedingEmbedding(self::CURRENT_MODEL, 1));
    }

    public function testFindIdsNeedingEmbeddingTreatsOtherModelAsCurrent(): void
    {
        [$missing, $current] = $this->createArticles();

        self::assertSame([$current, $missing], $this->repository->findIdsNeedingEmbedding(self::OLD_MODEL, 10));
    }

    public function testAnArticleQueuedWithinTheRetryTimeIsLeftOut(): void
    {
        [$missing, , $outdated] = $this->createArticles();

        $this->repository->markEmbeddingRequested([$outdated], new \DateTimeImmutable('2026-12-02 11:30:00'));
        $this->em->clear();

        self::assertSame([$missing], $this->repository->findIdsNeedingEmbedding(self::CURRENT_MODEL, 10, new \DateTimeImmutable('2026-12-02 11:00:00')));
        self::assertSame([$outdated, $missing], $this->repository->findIdsNeedingEmbedding(self::CURRENT_MODEL, 10, new \DateTimeImmutable('2026-12-02 11:30:01')));
        self::assertSame([$outdated, $missing], $this->repository->findIdsNeedingEmbedding(self::CURRENT_MODEL, 10), 'without a time every article counts');
        self::assertSame('2026-12-02 11:30:00', $this->repository->findById($outdated)?->getEmbeddingRequestedAt()?->format('Y-m-d H:i:s'));
    }

    public function testMarkingNoArticleChangesNothing(): void
    {
        [$missing] = $this->createArticles();

        $this->repository->markEmbeddingRequested([], new \DateTimeImmutable('2026-12-02 11:30:00'));
        $this->em->clear();

        self::assertNull($this->repository->findById($missing)?->getEmbeddingRequestedAt());
    }

    public function testAnArticleIsQueuedForSentimentOnlyOnce(): void
    {
        [$missing, $current, $outdated] = $this->createArticles();
        $scored = $this->repository->findById($current);
        self::assertInstanceOf(Article::class, $scored);
        $scored->setSentimentScore(0.5);
        $this->em->flush();

        self::assertSame([$outdated, $missing], $this->repository->findIdsWithoutSentiment(10));

        $this->repository->markSentimentRequested([$outdated], new \DateTimeImmutable('2026-12-02 11:30:00'));
        $this->em->clear();

        self::assertSame([$missing], $this->repository->findIdsWithoutSentiment(10));
        self::assertSame('2026-12-02 11:30:00', $this->repository->findById($outdated)?->getSentimentRequestedAt()?->format('Y-m-d H:i:s'));
    }

    public function testGetEmbeddingStatsSplitsCurrentOutdatedAndMissing(): void
    {
        $this->createArticles();

        self::assertSame([
            'total' => 3,
            'with_embedding' => 1,
            'outdated' => 1,
            'without_embedding' => 1,
        ], $this->repository->getEmbeddingStats(self::CURRENT_MODEL));
    }

    /**
     * @return array{int, int, int} ids of the article without vector, with a current vector, with an outdated vector
     */
    private function createArticles(): array
    {
        $source = $this->createSource();
        $missing = $this->createArticle($source, 'missing', '2026-11-01 10:00:00', null);
        $current = $this->createArticle($source, 'current', '2026-11-02 10:00:00', self::CURRENT_MODEL);
        $outdated = $this->createArticle($source, 'outdated', '2026-11-03 10:00:00', self::OLD_MODEL);
        $this->em->flush();

        return [(int) $missing->getId(), (int) $current->getId(), (int) $outdated->getId()];
    }

    private function createArticle(Source $source, string $slug, string $fetchedAt, ?string $model): Article
    {
        $article = new Article(
            'Embedding ' . $slug,
            'https://example.com/embedding/' . $slug,
            $source,
            new \DateTimeImmutable($fetchedAt),
        );
        if ($model !== null) {
            $article->setEmbedding('[0.1,0.2]', $model);
        }

        $this->em->persist($article);

        return $article;
    }

    private function createSource(): Source
    {
        $category = new Category('Embedding', 'embedding-test', 10, '#3B82F6');
        $this->em->persist($category);

        $source = new Source(
            'Embedding Source',
            'https://example.com/embedding-feed.xml',
            $category,
            new \DateTimeImmutable('2026-11-01 09:00:00'),
        );
        $this->em->persist($source);

        return $source;
    }
}
