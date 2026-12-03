<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\AI;

use App\Shared\AI\Entity\ModelCall;
use App\Shared\AI\Repository\ModelCallRepository;
use App\Shared\AI\Repository\ModelCallRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(ModelCallRepository::class)]
final class ModelCallRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private ModelCallRepositoryInterface $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->em->getConnection()->executeStatement('DELETE FROM model_call');
        $this->repository = self::getContainer()->get(ModelCallRepositoryInterface::class);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testCallsSinceATimeAreFound(): void
    {
        $this->repository->add(new ModelCall('old/model', 100, true, new \DateTimeImmutable('2026-12-02 09:59:59')));
        $this->repository->add(new ModelCall('a/model', 1500, true, new \DateTimeImmutable('2026-12-02 10:00:00')));
        $this->repository->add(new ModelCall('b/model', 30000, false, new \DateTimeImmutable('2026-12-03 09:00:00')));

        $calls = $this->repository->findSince(new \DateTimeImmutable('2026-12-02 10:00:00'));
        usort($calls, static fn (array $a, array $b): int => $a['model'] <=> $b['model']);

        self::assertSame([
            [
                'model' => 'a/model',
                'durationMs' => 1500,
                'succeeded' => true,
            ],
            [
                'model' => 'b/model',
                'durationMs' => 30000,
                'succeeded' => false,
            ],
        ], $calls);
    }

    public function testAddDoesNotFlushOtherEntities(): void
    {
        $call = new ModelCall('a/model', 10, true, new \DateTimeImmutable('2026-12-03 10:00:00'));
        $this->em->persist($call);

        $this->repository->add(new ModelCall('b/model', 20, true, new \DateTimeImmutable('2026-12-03 10:00:00')));

        self::assertNull($call->getId(), 'The persisted but unflushed call stays unflushed');
        self::assertSame(['b/model'], array_column($this->repository->findSince(new \DateTimeImmutable('2026-12-01')), 'model'));
        $this->em->clear();
    }

    public function testCallsBeforeTheCutoffAreDeleted(): void
    {
        $this->repository->add(new ModelCall('old/model', 100, true, new \DateTimeImmutable('2026-11-01 09:59:59')));
        $this->repository->add(new ModelCall('new/model', 100, true, new \DateTimeImmutable('2026-11-01 10:00:00')));

        self::assertSame(1, $this->repository->deleteBefore(new \DateTimeImmutable('2026-11-01 10:00:00')));
        self::assertSame(['new/model'], array_column($this->repository->findSince(new \DateTimeImmutable('2026-01-01')), 'model'));
    }
}
