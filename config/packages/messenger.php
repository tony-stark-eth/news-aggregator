<?php

declare(strict_types=1);

use App\Article\Message\EnrichArticleMessage;
use App\Article\Message\FetchFullTextMessage;
use App\Article\Message\RescoreArticlesMessage;
use App\Chat\Message\GenerateEmbeddingMessage;
use App\Digest\Message\GenerateDigestMessage;
use App\Enrichment\Message\CompareCoverageMessage;
use App\Enrichment\Message\ScoreSentimentMessage;
use App\Notification\Message\SendNotificationMessage;
use App\Source\Message\FetchSourceMessage;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'messenger' => [
            // Uncomment to send failed messages to this transport for later handling:
            // 'failure_transport' => 'failed',
            'transports' => [
                'async' => [
                    'dsn' => 'doctrine://default',
                    'retry_strategy' => [
                        'max_retries' => 3,
                        'multiplier' => 2,
                        'delay' => 1000,
                        'max_delay' => 0,
                    ],
                ],
                'async_enrich' => [
                    'dsn' => 'doctrine://default?queue_name=enrich',
                    'retry_strategy' => [
                        'max_retries' => 2,
                        'multiplier' => 3,
                        'delay' => 5000,
                        'max_delay' => 60000,
                    ],
                ],
                // Embedding, sentiment and story coverage jobs, consumed by the enrichment worker before
                // async_enrich. A queue of their own, so they never count as enrichment backlog;
                // the backfills keep it short with --max-queue-depth (#253)
                'async_background' => [
                    'dsn' => 'doctrine://default?queue_name=background',
                    'retry_strategy' => [
                        'max_retries' => 2,
                        'multiplier' => 3,
                        'delay' => 5000,
                        'max_delay' => 60000,
                    ],
                ],
                'async_fulltext' => [
                    'dsn' => 'doctrine://default?queue_name=fulltext',
                    'retry_strategy' => [
                        'max_retries' => 2,
                        'multiplier' => 3,
                        'delay' => 10000,
                        'max_delay' => 120000,
                    ],
                ],
            ],
            'routing' => [
                FetchSourceMessage::class => 'async',
                SendNotificationMessage::class => 'async',
                GenerateDigestMessage::class => 'async',
                RescoreArticlesMessage::class => 'async',
                FetchFullTextMessage::class => 'async_fulltext',
                EnrichArticleMessage::class => 'async_enrich',
                GenerateEmbeddingMessage::class => 'async_background',
                ScoreSentimentMessage::class => 'async_background',
                CompareCoverageMessage::class => 'async_background',
            ],
        ],
    ]);

    // The scheduler_fetch transport is auto-registered by #[AsSchedule('fetch')]
    // on FetchScheduleProvider — no manual config needed.
};
