<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Digest\Entity\DigestConfig;
use App\Digest\Entity\DigestLog;
use App\Digest\Repository\DigestLogRepository;
use App\Digest\Repository\DigestLogRepositoryInterface;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(DigestLogRepository::class)]
final class DigestLogRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private DigestLogRepositoryInterface $logs;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->logs = self::getContainer()->get(DigestLogRepositoryInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testFindRecentForUserCanBeNarrowedToOneDigestAndNeverShowsOthers(): void
    {
        $user = new User('digest-repo@example.com', 'hashed');
        $other = new User('digest-repo-other@example.com', 'hashed');
        $now = new \DateTimeImmutable('2026-12-03T07:00:00+00:00');
        $morning = new DigestConfig('Morning', '0 7 * * *', $user, $now);
        $evening = new DigestConfig('Evening', '0 19 * * *', $user, $now);
        $foreign = new DigestConfig('Foreign', '0 7 * * *', $other, $now);
        $morningOld = new DigestLog($morning, $now->modify('-2 days'), 1, 'old', true);
        $morningNew = new DigestLog($morning, $now->modify('-1 day'), 1, 'new', true);
        $eveningLog = new DigestLog($evening, $now, 1, 'evening', true);
        $foreignLog = new DigestLog($foreign, $now->modify('+1 day'), 1, 'foreign', true);
        foreach ([$user, $other, $morning, $evening, $foreign, $morningOld, $morningNew, $eveningLog, $foreignLog] as $entity) {
            $this->em->persist($entity);
        }

        $this->em->flush();
        $this->em->clear();

        self::assertSame(
            ['evening', 'new', 'old'],
            array_map(static fn (DigestLog $log): string => $log->getContent(), $this->logs->findRecentForUser($user, 10)),
        );
        self::assertSame(
            ['new', 'old'],
            array_map(static fn (DigestLog $log): string => $log->getContent(), $this->logs->findRecentForUser($user, 10, $this->em->find(DigestConfig::class, $morning->getId()))),
        );
        self::assertSame(
            ['new'],
            array_map(static fn (DigestLog $log): string => $log->getContent(), $this->logs->findRecentForUser($user, 1, $this->em->find(DigestConfig::class, $morning->getId()))),
        );
        // another user's configuration yields nothing for this user
        self::assertSame([], $this->logs->findRecentForUser($user, 10, $this->em->find(DigestConfig::class, $foreign->getId())));
    }
}
