<?php

declare(strict_types=1);

namespace App\Chat\Command;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Chat\Message\GenerateEmbeddingMessage;
use App\Chat\Service\EmbeddingBreakerInterface;
use App\Chat\Service\EmbeddingServiceInterface;
use App\Shared\AI\Service\AiAvailabilityInterface;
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
 * Queues embedding jobs for articles without a vector of the configured model. The maintenance
 * schedule runs it every few minutes with a small limit and --max-queue-depth, so the backlog
 * drains as a trickle below the rate limit of the free model (#253).
 */
#[AsCommand(
    name: 'app:embed-articles',
    description: 'Dispatch embedding jobs for articles without an embedding of the configured model',
)]
final class EmbedArticlesCommand extends Command
{
    /**
     * A queued or failed article is queued again after this time at the earliest.
     */
    public const int RETRY_AFTER_MINUTES = 60;

    private const int DEFAULT_LIMIT = 200;

    public function __construct(
        private readonly ArticleRepositoryInterface $articleRepository,
        private readonly MessageBusInterface $messageBus,
        private readonly EmbeddingServiceInterface $embeddingService,
        private readonly EmbeddingBreakerInterface $breaker,
        private readonly QueueDepthServiceInterface $queueDepth,
        private readonly ClockInterface $clock,
        private readonly AiAvailabilityInterface $aiAvailability,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Max articles to dispatch (0 = all)', (string) self::DEFAULT_LIMIT);
        $this->addOption('max-queue-depth', null, InputOption::VALUE_REQUIRED, 'Keep the background queue at or below this many messages');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show count without dispatching');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $model = $this->embeddingService->getModel();
        $dryRun = $input->getOption('dry-run') === true;

        if (! $this->aiAvailability->isAvailable() || $model === '') {
            $io->note('No AI endpoint or no embedding model configured; no embedding jobs dispatched.');

            return Command::SUCCESS;
        }

        if (! $dryRun && $this->breaker->isPaused($model)) {
            $io->note(sprintf('%s is paused after repeated failures; no jobs dispatched.', $model));

            return Command::SUCCESS;
        }

        $limit = $this->limit($input);
        if ($limit === 0) {
            $io->note('The background queue is full; no jobs dispatched.');

            return Command::SUCCESS;
        }

        $now = $this->clock->now();
        $ids = $this->articleRepository->findIdsNeedingEmbedding(
            $model,
            $limit,
            $now->modify(sprintf('-%d minutes', self::RETRY_AFTER_MINUTES)),
        );

        if ($ids === []) {
            $io->success(sprintf('No articles need embeddings from %s.', $model));

            return Command::SUCCESS;
        }

        if ($dryRun) {
            $io->info(sprintf('Found %d articles without an embedding from %s (dry run).', \count($ids), $model));

            return Command::SUCCESS;
        }

        // Marked first, so the next run does not pick the same articles while their jobs wait
        $this->articleRepository->markEmbeddingRequested($ids, $now);
        foreach ($ids as $id) {
            $this->messageBus->dispatch(new GenerateEmbeddingMessage($id));
        }

        $io->success(sprintf('Dispatched %d embedding jobs for %s.', \count($ids), $model));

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
            $limit = 10_000;
        }

        $maxDepth = $input->getOption('max-queue-depth');
        if (! \is_string($maxDepth)) {
            return $limit;
        }

        return max(0, min($limit, (int) $maxDepth - $this->queueDepth->getBackgroundQueueDepth()));
    }
}
