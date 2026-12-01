<?php

declare(strict_types=1);

namespace App\Enrichment\Command;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Enrichment\Message\ScoreSentimentMessage;
use App\Shared\Service\QueueDepthServiceInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Queues sentiment jobs for articles without a score. Each article is queued once: scoring is
 * rule-based, and an article without sentiment words would get no score at any later run (#253).
 */
#[AsCommand(
    name: 'app:backfill-sentiment',
    description: 'Dispatch sentiment scoring jobs for articles without a score',
)]
final class BackfillSentimentCommand extends Command
{
    public function __construct(
        private readonly ArticleRepositoryInterface $articleRepository,
        private readonly MessageBusInterface $messageBus,
        private readonly QueueDepthServiceInterface $queueDepth,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Max articles to dispatch (0 = all)', '500');
        $this->addOption('max-queue-depth', null, InputOption::VALUE_REQUIRED, 'Keep the background queue at or below this many messages');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show count without dispatching');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $limit = $this->limit($input);
        if ($limit === 0) {
            $io->note('The background queue is full; no jobs dispatched.');

            return Command::SUCCESS;
        }

        $ids = $this->articleRepository->findIdsWithoutSentiment($limit);

        if ($ids === []) {
            $io->success('No article is waiting for a sentiment score.');

            return Command::SUCCESS;
        }

        if ($input->getOption('dry-run') === true) {
            $io->info(sprintf('Found %d articles without sentiment (dry run).', \count($ids)));

            return Command::SUCCESS;
        }

        $this->articleRepository->markSentimentRequested($ids, $this->clock->now());
        foreach ($ids as $id) {
            $this->messageBus->dispatch(new ScoreSentimentMessage($id));
        }

        $io->success(sprintf('Dispatched %d sentiment scoring jobs.', \count($ids)));

        return Command::SUCCESS;
    }

    /**
     * The --limit, lowered to the room left in the background queue when --max-queue-depth is set.
     */
    private function limit(InputInterface $input): int
    {
        /** @var string $limitOption */
        $limitOption = $input->getOption('limit');
        $limit = (int) $limitOption;
        if ($limit <= 0) {
            $limit = 100_000;
        }

        $maxDepth = $input->getOption('max-queue-depth');
        if (! \is_string($maxDepth)) {
            return $limit;
        }

        return max(0, min($limit, (int) $maxDepth - $this->queueDepth->getBackgroundQueueDepth()));
    }
}
