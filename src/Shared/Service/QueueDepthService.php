<?php

declare(strict_types=1);

namespace App\Shared\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final readonly class QueueDepthService implements QueueDepthServiceInterface
{
    public const string ENRICH_QUEUE = 'enrich';

    public const string BACKGROUND_QUEUE = 'background';

    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function getEnrichQueueDepth(): int
    {
        return $this->depth(self::ENRICH_QUEUE);
    }

    public function getBackgroundQueueDepth(): int
    {
        return $this->depth(self::BACKGROUND_QUEUE);
    }

    private function depth(string $queue): int
    {
        try {
            /** @var int|string|false $count */
            $count = $this->connection->fetchOne(
                'SELECT COUNT(*) FROM messenger_messages WHERE queue_name = :queue',
                [
                    'queue' => $queue,
                ],
            );

            return is_numeric($count) ? (int) $count : 0;
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to query {queue} queue depth: {error}', [
                'queue' => $queue,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }
}
