<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Mcp\McpArticle;
use App\Mcp\McpCaller;
use App\Mcp\McpJson;
use App\Notification\Entity\NotificationLog;
use App\Notification\Repository\NotificationLogRepositoryInterface;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\ToolAnnotations;

/**
 * The caller's alert matches, the same rows as `/feeds/alerts.atom`. Mute rules do not apply, as everywhere in alerts.
 */
final readonly class AlertMatchTools
{
    public const int MAX_LIMIT = 50;

    public function __construct(
        private McpCaller $caller,
        private NotificationLogRepositoryInterface $notificationLogRepository,
    ) {
    }

    #[McpTool(
        name: 'recent_alert_matches',
        title: 'Recent alert matches',
        description: 'The user\'s newest alert matches: when, which rule (id, name), how it matched, the delivery status (sent, skipped, failed), the AI severity (1 to 10) and explanation when the rule has the AI check, and the article (id, title, source, category, published, url, summary, keywords, sentiment).',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function recentAlertMatches(
        #[Schema(description: 'Number of matches.', minimum: 1, maximum: self::MAX_LIMIT)]
        int $limit = 20,
    ): TextContent {
        $matches = $this->notificationLogRepository->findRecentForUser($this->caller->user(), max(1, min(self::MAX_LIMIT, $limit)));

        return McpJson::text(array_map(static fn (NotificationLog $match): array => [
            'id' => (int) $match->getId(),
            'matchedAt' => $match->getSentAt()->format(\DATE_ATOM),
            'rule' => [
                'id' => (int) $match->getAlertRule()->getId(),
                'name' => $match->getAlertRule()->getName(),
            ],
            'matchType' => $match->getMatchType(),
            'delivery' => $match->getDeliveryStatus()->value,
            'aiSeverity' => $match->getAiSeverity(),
            'aiExplanation' => $match->getAiExplanation(),
            'article' => McpArticle::brief($match->getArticle()),
        ], $matches));
    }
}
