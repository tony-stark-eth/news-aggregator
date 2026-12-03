<?php

declare(strict_types=1);

namespace App\Enrichment\Command;

use App\Enrichment\Coverage\CoverageBudgetInterface;
use App\Enrichment\Coverage\CoverageDispatcherInterface;
use App\Shared\AI\Service\AiAvailabilityInterface;
use App\Shared\Service\QueueDepthServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Queues AI coverage comparisons for the stories that need one (App\Article\Cluster\CoverageCriteria), within the
 * daily cap COVERAGE_DAILY_LIMIT. The maintenance schedule runs it every 10 minutes with a small limit and
 * --max-queue-depth. Without an AI endpoint it queues nothing.
 */
#[AsCommand(
    name: 'app:compare-coverage',
    description: 'Dispatch AI coverage comparison jobs for stories with 3 or more sources',
)]
final class CompareCoverageCommand extends Command
{
    public const int DEFAULT_LIMIT = 3;

    public function __construct(
        private readonly CoverageDispatcherInterface $dispatcher,
        private readonly CoverageBudgetInterface $budget,
        private readonly QueueDepthServiceInterface $queueDepth,
        private readonly AiAvailabilityInterface $aiAvailability,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Max stories to dispatch', (string) self::DEFAULT_LIMIT);
        $this->addOption('max-queue-depth', null, InputOption::VALUE_REQUIRED, 'Keep the background queue at or below this many messages');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show the stories without dispatching');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (! $this->aiAvailability->isAvailable()) {
            $io->note('No AI endpoint configured; no coverage comparisons dispatched.');

            return Command::SUCCESS;
        }

        $remaining = $this->budget->remaining();
        if ($remaining === 0) {
            $io->note('The daily limit of coverage comparisons is reached.');

            return Command::SUCCESS;
        }

        $limit = min($this->limit($input), $remaining);
        if ($limit === 0) {
            $io->note('The background queue is full; no jobs dispatched.');

            return Command::SUCCESS;
        }

        return $this->queue($io, $limit, $input->getOption('dry-run') === true);
    }

    private function queue(SymfonyStyle $io, int $limit, bool $dryRun): int
    {
        $ids = $dryRun ? $this->dispatcher->candidates($limit) : $this->dispatcher->dispatch($limit);
        if ($ids === []) {
            $io->success('No story is waiting for a coverage comparison.');
        } elseif ($dryRun) {
            $io->info(\sprintf('Found %d stories for a coverage comparison (dry run): %s', \count($ids), implode(', ', $ids)));
        } else {
            $io->success(\sprintf('Dispatched %d coverage comparison jobs.', \count($ids)));
        }

        return Command::SUCCESS;
    }

    /**
     * The --limit, lowered to the room left in the background queue when --max-queue-depth is set.
     */
    private function limit(InputInterface $input): int
    {
        /** @var string $limitOption */
        $limitOption = $input->getOption('limit');
        $limit = max(0, (int) $limitOption);

        $maxDepth = $input->getOption('max-queue-depth');
        if (! \is_string($maxDepth)) {
            return $limit;
        }

        return max(0, min($limit, (int) $maxDepth - $this->queueDepth->getBackgroundQueueDepth()));
    }
}
