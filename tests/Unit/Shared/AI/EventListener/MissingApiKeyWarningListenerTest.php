<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\EventListener;

use App\Shared\AI\EventListener\MissingApiKeyWarningListener;
use App\Shared\AI\Platform\AiEndpoint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Worker;

#[CoversClass(MissingApiKeyWarningListener::class)]
final class MissingApiKeyWarningListenerTest extends TestCase
{
    public function testTheEnrichmentWorkerWarnsOnceWhenTheKeyIsMissing(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with(self::stringContains('OPENROUTER_API_KEY is empty'));

        new MissingApiKeyWarningListener($logger, new AiEndpoint(openRouterApiKey: ''))->onWorkerStarted($this->workerStarted('async_enrich'));
    }

    public function testTheWarningAlsoFiresWhenEnrichmentIsOneOfSeveralTransports(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        new MissingApiKeyWarningListener($logger, new AiEndpoint(openRouterApiKey: ''))->onWorkerStarted($this->workerStarted('async', 'async_enrich'));
    }

    public function testAConfiguredKeyLogsNothing(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        new MissingApiKeyWarningListener($logger, new AiEndpoint(openRouterApiKey: 'sk-or-test'))->onWorkerStarted($this->workerStarted('async_enrich'));
    }

    public function testWorkersOfOtherQueuesStayQuiet(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        new MissingApiKeyWarningListener($logger, new AiEndpoint(openRouterApiKey: ''))->onWorkerStarted($this->workerStarted('async', 'async_fulltext'));
    }

    private function workerStarted(string ...$transports): WorkerStartedEvent
    {
        $receivers = [];
        foreach ($transports as $transport) {
            $receivers[$transport] = self::createStub(ReceiverInterface::class);
        }

        return new WorkerStartedEvent(new Worker($receivers, self::createStub(MessageBusInterface::class)));
    }
}
