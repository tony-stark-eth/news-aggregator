<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Command;

use App\Shared\AI\Repository\ModelCallRepositoryInterface;
use App\Shared\Command\CleanupCommand;
use App\Shared\Service\ExpiredArticleRemoverInterface;
use App\Shared\Service\SettingsServiceInterface;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(CleanupCommand::class)]
final class CleanupCommandTest extends TestCase
{
    private Connection $connection;

    private ExpiredArticleRemoverInterface $expiredArticleRemover;

    private MockClock $clock;

    private ModelCallRepositoryInterface $modelCallRepository;

    protected function setUp(): void
    {
        $this->connection = $this->createStub(Connection::class);
        $this->expiredArticleRemover = $this->createStub(ExpiredArticleRemoverInterface::class);
        $this->clock = new MockClock('2026-04-04 12:00:00');
        $this->modelCallRepository = $this->createStub(ModelCallRepositoryInterface::class);
    }

    public function testReportsRetentionAndSucceeds(): void
    {
        $tester = $this->execute(180, 60);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Cleanup complete', $tester->getDisplay());
        self::assertStringContainsString('180 days articles', $tester->getDisplay());
        self::assertStringContainsString('60 days logs', $tester->getDisplay());
    }

    public function testRemovesArticlesOlderThanTheArticleRetention(): void
    {
        $remover = $this->createMock(ExpiredArticleRemoverInterface::class);
        $remover->expects(self::once())
            ->method('removeFetchedBefore')
            ->with(self::callback(
                static fn (\DateTimeImmutable $cutoff): bool => $cutoff->format('Y-m-d H:i:s') === '2026-01-04 12:00:00',
            ))
            ->willReturn(12);
        $this->expiredArticleRemover = $remover;

        $tester = $this->execute(90, 30);

        self::assertStringContainsString('Deleted 12 old articles', $tester->getDisplay());
    }

    public function testPrunesStoriesAfterRemovingArticles(): void
    {
        $calls = [];
        $remover = $this->createMock(ExpiredArticleRemoverInterface::class);
        $remover->expects(self::once())->method('removeFetchedBefore')
            ->willReturnCallback(static function () use (&$calls): int {
                $calls[] = 'remove';

                return 0;
            });
        $remover->expects(self::once())->method('pruneStories')
            ->willReturnCallback(static function () use (&$calls): int {
                $calls[] = 'prune';

                return 4;
            });
        $this->expiredArticleRemover = $remover;

        $tester = $this->execute(90, 30);

        self::assertSame(['remove', 'prune'], $calls);
        self::assertStringContainsString('Deleted 4 stories with fewer than two articles left', $tester->getDisplay());
    }

    public function testDeletesAiCallRecordsOlderThanTheLogRetention(): void
    {
        $repository = $this->createMock(ModelCallRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('deleteBefore')
            ->with(self::callback(
                static fn (\DateTimeImmutable $cutoff): bool => $cutoff->format('Y-m-d H:i:s') === '2026-03-05 12:00:00',
            ))
            ->willReturn(7);
        $this->modelCallRepository = $repository;

        $tester = $this->execute(90, 30);

        self::assertStringContainsString('Deleted 7 old AI call records', $tester->getDisplay());
    }

    public function testDeletesLogsOlderThanTheLogRetention(): void
    {
        $statements = [];
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::exactly(2))
            ->method('executeStatement')
            ->willReturnCallback(static function (string $sql, array $params) use (&$statements): int {
                $statements[] = [$sql, $params];

                return \count($statements) + 3;
            });
        $this->connection = $connection;

        $tester = $this->execute(90, 30);

        self::assertSame([
            ['DELETE FROM notification_log WHERE sent_at < :cutoff', [
                'cutoff' => '2026-03-05 12:00:00',
            ]],
            ['DELETE FROM digest_log WHERE generated_at < :cutoff', [
                'cutoff' => '2026-03-05 12:00:00',
            ]],
        ], $statements);
        self::assertStringContainsString('Deleted 4 old notification logs', $tester->getDisplay());
        self::assertStringContainsString('Deleted 5 old digest logs', $tester->getDisplay());
    }

    private function execute(int $retentionArticles, int $retentionLogs): CommandTester
    {
        $settings = $this->createStub(SettingsServiceInterface::class);
        $settings->method('getRetentionArticles')->willReturn($retentionArticles);
        $settings->method('getRetentionLogs')->willReturn($retentionLogs);

        $tester = new CommandTester(new CleanupCommand(
            $this->connection,
            $this->clock,
            $settings,
            $this->expiredArticleRemover,
            $this->modelCallRepository,
        ));
        $tester->execute([]);

        return $tester;
    }
}
