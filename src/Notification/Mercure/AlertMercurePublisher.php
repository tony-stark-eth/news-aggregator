<?php

declare(strict_types=1);

namespace App\Notification\Mercure;

use App\Article\Entity\Article;
use App\Notification\Entity\AlertRule;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tells open pages (browser, PWA, desktop shell) about an alert match so they can show a native notification
 * (assets/ts/alert-notifications.ts). Never throws: a hub outage must not break alert dispatch.
 */
final readonly class AlertMercurePublisher implements AlertMercurePublisherInterface
{
    /**
     * Followed by the id of the rule's owner: alert rules belong to one user, and so do their matches
     */
    public const string TOPIC_ALERTS = '/alerts/';

    public function __construct(
        private HubInterface $hub,
        private UrlGeneratorInterface $urlGenerator,
        private LoggerInterface $logger,
    ) {
    }

    public function publishAlertMatch(AlertRule $rule, Article $article): void
    {
        $articleId = $article->getId();
        $userId = $rule->getUser()->getId();
        if ($articleId === null || $userId === null) {
            return;
        }

        try {
            $json = json_encode([
                'type' => 'alert',
                'rule' => $rule->getName(),
                'urgency' => $rule->getUrgency()->value,
                'articleId' => $articleId,
                'title' => $article->getTitle(),
                'url' => $this->urlGenerator->generate('app_search', [
                    'q' => $article->getTitle(),
                ]),
            ], JSON_THROW_ON_ERROR);
            $this->hub->publish(new Update(self::TOPIC_ALERTS . $userId, $json));
        } catch (\Throwable $e) {
            $this->logger->warning('Mercure alert publish failed for article {id}: {error}', [
                'id' => $articleId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
