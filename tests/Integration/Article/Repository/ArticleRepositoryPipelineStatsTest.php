<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article\Repository;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepository;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\ValueObject\EnrichmentStatus;
use App\Article\ValueObject\FullTextStatus;
use App\Shared\Entity\Category;
use App\Shared\ValueObject\EnrichmentMethod;
use App\Source\Entity\Source;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(ArticleRepository::class)]
final class ArticleRepositoryPipelineStatsTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->em->getConnection()->executeStatement('DELETE FROM article');
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testCountsOnlyRecentFullTextFailures(): void
    {
        $category = new Category('Pipeline', 'pipeline-test', 10, '#3B82F6');
        $source = new Source('Pipeline Source', 'https://example.com/pipeline.xml', $category, new \DateTimeImmutable('2026-11-01 09:00:00'));
        $this->em->persist($category);
        $this->em->persist($source);
        $this->createArticle($source, 'old-failure', '2026-12-01 13:59:59', FullTextStatus::Failed);
        $this->createArticle($source, 'recent-failure', '2026-12-01 14:00:00', FullTextStatus::Failed);
        $this->createArticle($source, 'pending', '2026-11-01 10:00:00', FullTextStatus::Pending);
        $this->em->flush();

        $stats = self::getContainer()->get(ArticleRepositoryInterface::class)->getPipelineStats(new \DateTimeImmutable('2026-12-01 14:00:00'));

        self::assertSame(1, $stats['failed_fulltext']);
        self::assertSame(1, $stats['pending_fulltext']);
    }

    public function testThroughputCountsArticlesEnrichedInTheWindow(): void
    {
        $category = new Category('Pipeline', 'pipeline-test', 10, '#3B82F6');
        $source = new Source('Pipeline Source', 'https://example.com/pipeline.xml', $category, new \DateTimeImmutable('2026-11-01 09:00:00'));
        $this->em->persist($category);
        $this->em->persist($source);
        $this->createEnrichedArticle($source, 'too-old', '2026-12-02 13:00:00', '2026-12-02 14:00:00', EnrichmentMethod::Ai);
        $this->createEnrichedArticle($source, 'first-in-window', '2026-12-02 14:00:00', '2026-12-02 14:00:01', EnrichmentMethod::Ai);
        $this->createEnrichedArticle($source, 'rule-based', '2026-12-03 10:00:00', '2026-12-03 10:00:00', EnrichmentMethod::RuleBased);
        $this->createEnrichedArticle($source, 'ai', '2026-12-03 13:00:00', '2026-12-03 13:10:00', EnrichmentMethod::Ai);
        $this->createEnrichedArticle($source, 'in-the-future', '2026-12-03 14:00:00', '2026-12-03 14:00:01', EnrichmentMethod::Ai);
        $this->em->flush();

        $throughput = self::getContainer()->get(ArticleRepositoryInterface::class)
            ->getEnrichmentThroughput(new \DateTimeImmutable('2026-12-03 14:00:00'), 24);

        self::assertSame(3, $throughput->total);
        self::assertSame(2, $throughput->ai);
        self::assertSame(1, $throughput->medianWaitSeconds);
        self::assertSame(600, $throughput->p90WaitSeconds);
    }

    private function createEnrichedArticle(Source $source, string $slug, string $fetchedAt, string $enrichedAt, EnrichmentMethod $method): void
    {
        $article = new Article('Pipeline ' . $slug, 'https://example.com/pipeline/' . $slug, $source, new \DateTimeImmutable($fetchedAt));
        $article->setEnrichmentMethod($method);
        $article->setEnrichmentStatus(EnrichmentStatus::Pending);
        $article->completeEnrichment(new \DateTimeImmutable($enrichedAt));
        $this->em->persist($article);
    }

    private function createArticle(Source $source, string $slug, string $fetchedAt, FullTextStatus $status): void
    {
        $article = new Article('Pipeline ' . $slug, 'https://example.com/pipeline/' . $slug, $source, new \DateTimeImmutable($fetchedAt));
        $article->setFullTextStatus($status);
        $this->em->persist($article);
    }
}
