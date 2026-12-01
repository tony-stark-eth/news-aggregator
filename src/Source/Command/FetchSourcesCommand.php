<?php

declare(strict_types=1);

namespace App\Source\Command;

use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Service\SourceFetchDispatcherInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:fetch-sources',
    description: 'Dispatch fetch messages for all enabled sources',
)]
final class FetchSourcesCommand extends Command
{
    public function __construct(
        private readonly SourceRepositoryInterface $sourceRepository,
        private readonly SourceFetchDispatcherInterface $fetchDispatcher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $sources = $this->sourceRepository->findEnabled();
        $dispatched = $this->fetchDispatcher->dispatch($sources);

        foreach ($sources as $source) {
            $io->info(sprintf('Dispatched fetch for: %s', $source->getName()));
        }

        $io->success(sprintf('Dispatched %d fetch messages.', $dispatched));

        return Command::SUCCESS;
    }
}
