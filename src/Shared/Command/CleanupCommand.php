<?php

declare(strict_types=1);

namespace App\Shared\Command;

use App\Shared\AI\Repository\ModelCallRepositoryInterface;
use App\Shared\Service\ExpiredArticleRemoverInterface;
use App\Shared\Service\SettingsServiceInterface;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:cleanup',
    description: 'Delete old articles and logs based on retention policy',
)]
final class CleanupCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
        private readonly SettingsServiceInterface $settingsService,
        private readonly ExpiredArticleRemoverInterface $expiredArticleRemover,
        private readonly ModelCallRepositoryInterface $modelCallRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $retentionArticleDays = $this->settingsService->getRetentionArticles();
        $retentionLogDays = $this->settingsService->getRetentionLogs();

        $articleCutoff = $this->clock->now()->modify(sprintf('-%d days', $retentionArticleDays));

        // Bookmarked articles are kept regardless of age
        $articleDeleted = $this->expiredArticleRemover->removeFetchedBefore($articleCutoff);
        $io->info(sprintf('Deleted %d old articles.', $articleDeleted));
        $io->info(sprintf('Deleted %d stories with fewer than two articles left.', $this->expiredArticleRemover->pruneStories()));

        $logCutoff = $this->clock->now()->modify(sprintf('-%d days', $retentionLogDays));

        // Delete old notification logs
        $notificationLogDeleted = $this->connection->executeStatement(
            'DELETE FROM notification_log WHERE sent_at < :cutoff',
            [
                'cutoff' => $logCutoff->format('Y-m-d H:i:s'),
            ],
        );
        $io->info(sprintf('Deleted %d old notification logs.', (int) $notificationLogDeleted));

        // Delete old digest logs
        $digestLogDeleted = $this->connection->executeStatement(
            'DELETE FROM digest_log WHERE generated_at < :cutoff',
            [
                'cutoff' => $logCutoff->format('Y-m-d H:i:s'),
            ],
        );
        $io->info(sprintf('Deleted %d old digest logs.', (int) $digestLogDeleted));

        $modelCallsDeleted = $this->modelCallRepository->deleteBefore($logCutoff);
        $io->info(sprintf('Deleted %d old AI call records.', $modelCallsDeleted));

        $io->success(sprintf(
            'Cleanup complete. Retention: %d days articles, %d days logs.',
            $retentionArticleDays,
            $retentionLogDays,
        ));

        return Command::SUCCESS;
    }
}
