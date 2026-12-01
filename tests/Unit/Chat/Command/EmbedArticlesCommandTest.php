<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Command;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Chat\Command\EmbedArticlesCommand;
use App\Chat\Message\GenerateEmbeddingMessage;
use App\Chat\Service\EmbeddingServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(EmbedArticlesCommand::class)]
final class EmbedArticlesCommandTest extends TestCase
{
    public function testDispatchesEmbeddingMessagesForArticlesWithoutEmbeddings(): void
    {
        $articleRepo = $this->createMock(ArticleRepositoryInterface::class);
        $articleRepo->expects(self::once())->method('findIdsNeedingEmbedding')
            ->with('embed-model', 200)
            ->willReturn([1, 2, 3]);

        $dispatched = [];
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::exactly(3))->method('dispatch')
            ->with(self::callback(static function (GenerateEmbeddingMessage $msg) use (&$dispatched): bool {
                $dispatched[] = $msg->articleId;

                return true;
            }))
            ->willReturn(new Envelope(new \stdClass()));

        $command = new EmbedArticlesCommand($articleRepo, $messageBus, $this->embeddingService());
        $tester = new CommandTester($command);
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Dispatched 3 embedding jobs for embed-model.', $tester->getDisplay());
        self::assertSame([1, 2, 3], $dispatched);
    }

    public function testDryRunShowsCountWithoutDispatching(): void
    {
        $articleRepo = $this->createMock(ArticleRepositoryInterface::class);
        $articleRepo->expects(self::once())->method('findIdsNeedingEmbedding')
            ->with('embed-model', 200)
            ->willReturn([1, 2]);

        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::never())->method('dispatch');

        $command = new EmbedArticlesCommand($articleRepo, $messageBus, $this->embeddingService());
        $tester = new CommandTester($command);
        $tester->execute([
            '--dry-run' => true,
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Found 2 articles without an embedding from embed-model (dry run).', $tester->getDisplay());
    }

    public function testNoArticlesNeedEmbeddings(): void
    {
        $articleRepo = $this->createMock(ArticleRepositoryInterface::class);
        $articleRepo->expects(self::once())->method('findIdsNeedingEmbedding')
            ->with('embed-model', 200)
            ->willReturn([]);

        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::never())->method('dispatch');

        $command = new EmbedArticlesCommand($articleRepo, $messageBus, $this->embeddingService());
        $tester = new CommandTester($command);
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('No articles need embeddings from embed-model.', $tester->getDisplay());
    }

    public function testCustomLimitIsPassedToRepository(): void
    {
        $articleRepo = $this->createMock(ArticleRepositoryInterface::class);
        $articleRepo->expects(self::once())->method('findIdsNeedingEmbedding')
            ->with('embed-model', 50)
            ->willReturn([]);

        $messageBus = $this->createStub(MessageBusInterface::class);

        $command = new EmbedArticlesCommand($articleRepo, $messageBus, $this->embeddingService());
        $tester = new CommandTester($command);
        $tester->execute([
            '--limit' => '50',
        ]);

        self::assertSame(0, $tester->getStatusCode());
    }

    public function testZeroLimitUsesHighDefault(): void
    {
        $articleRepo = $this->createMock(ArticleRepositoryInterface::class);
        $articleRepo->expects(self::once())->method('findIdsNeedingEmbedding')
            ->with('embed-model', 10_000)
            ->willReturn([]);

        $messageBus = $this->createStub(MessageBusInterface::class);

        $command = new EmbedArticlesCommand($articleRepo, $messageBus, $this->embeddingService());
        $tester = new CommandTester($command);
        $tester->execute([
            '--limit' => '0',
        ]);

        self::assertSame(0, $tester->getStatusCode());
    }

    private function embeddingService(): EmbeddingServiceInterface
    {
        $embeddingService = $this->createStub(EmbeddingServiceInterface::class);
        $embeddingService->method('getModel')->willReturn('embed-model');

        return $embeddingService;
    }
}
