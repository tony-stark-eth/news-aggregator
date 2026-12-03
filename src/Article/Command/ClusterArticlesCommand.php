<?php

declare(strict_types=1);

namespace App\Article\Command;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryCandidateSet;
use App\Article\Cluster\StoryClustererInterface;
use App\Article\Cluster\StoryClusterRefinerInterface;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Chat\Service\EmbeddingServiceInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs the story rules over articles already stored, oldest first, as if they arrived one by one: so the story views
 * are not empty right after the deploy. Articles that already belong to a story keep it; running it twice is safe.
 * Every story in that time gets its lift (StoryLift) recomputed, so stories formed before the lift existed get one too.
 * Then the articles with a vector of the configured embedding model refine the stories, oldest first
 * (StoryClusterRefinerInterface): misfits leave, articles outside a story join a similar one.
 */
#[AsCommand(
    name: 'app:cluster-articles',
    description: 'Group stored articles of the recent past into stories (rules, then embeddings)',
)]
final class ClusterArticlesCommand extends Command
{
    private const int ARTICLE_LIMIT = 100_000;

    public function __construct(
        private readonly StoryClusterRepositoryInterface $repository,
        private readonly StoryClustererInterface $clusterer,
        private readonly ClockInterface $clock,
        private readonly StoryClusterRefinerInterface $refiner,
        private readonly EmbeddingServiceInterface $embeddings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('since', null, InputOption::VALUE_REQUIRED, 'How far back: days ("7d") or hours ("48h")', '7d');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $since = $input->getOption('since');
        if (! \is_string($since) || preg_match('/^(\d+)([dh])$/', $since, $match) !== 1) {
            $io->error('--since takes a number of days or hours, for example 7d or 48h.');

            return Command::INVALID;
        }

        $articles = $this->repository->findStoryArticles(
            $this->clock->now()->modify(\sprintf('-%d %s', (int) $match[1], $match[2] === 'd' ? 'days' : 'hours')),
            self::ARTICLE_LIMIT,
        );
        usort($articles, static fn (StoryArticle $a, StoryArticle $b): int => [$a->seenAt, $a->id] <=> [$b->seenAt, $b->id]);

        $candidates = new StoryCandidateSet();
        $joined = 0;
        foreach ($articles as $article) {
            $clusterId = $this->clusterer->cluster($article, $candidates);
            $joined += $article->clusterId === null && $clusterId !== null ? 1 : 0;
        }

        $stories = [];
        foreach ($articles as $article) {
            $stories[$candidates->clusterOf($article->id) ?? 0] = true;
        }

        unset($stories[0]);
        $lifted = $this->relift(array_keys($stories));
        $io->success(\sprintf(
            '%d articles checked, %d joined a story. %d stories in that time, %d lifted by a new source.',
            \count($articles),
            $joined,
            \count($stories),
            $lifted,
        ));
        $this->refine($articles, $io);

        return Command::SUCCESS;
    }

    /**
     * @param list<StoryArticle> $articles oldest first
     */
    private function refine(array $articles, SymfonyStyle $io): void
    {
        $model = $this->embeddings->getModel();
        $joined = 0;
        $detached = 0;
        foreach ($articles as $article) {
            $refinement = $this->refiner->refine($article->id, $model);
            $joined += $refinement->joined ? 1 : 0;
            $detached += $refinement->detached ? 1 : 0;
        }

        $io->success(\sprintf('Embeddings (%s): %d joined a story, %d left one.', $model === '' ? 'no model' : $model, $joined, $detached));
    }

    /**
     * @param list<int> $clusterIds
     *
     * @return int the number of lifted stories
     */
    private function relift(array $clusterIds): int
    {
        $lifted = 0;
        foreach ($clusterIds as $clusterId) {
            $story = $this->repository->findById($clusterId);
            if ($story instanceof StoryCluster) {
                $this->repository->relift($story);
                $lifted += $story->getLiftedAt() instanceof \DateTimeImmutable ? 1 : 0;
            }
        }

        return $lifted;
    }
}
