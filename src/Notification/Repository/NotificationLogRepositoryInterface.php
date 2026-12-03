<?php

declare(strict_types=1);

namespace App\Notification\Repository;

use App\Notification\Entity\NotificationLog;
use App\Notification\ValueObject\DeliveryStatus;
use App\User\Entity\User;

interface NotificationLogRepositoryInterface
{
    /**
     * @return list<NotificationLog>
     */
    public function findRecent(int $limit, ?int $alertRuleId = null, ?DeliveryStatus $status = null): array;

    /**
     * Matches of the user's alert rules, newest first, with rule, article and source loaded.
     *
     * @return list<NotificationLog>
     */
    public function findRecentForUser(User $user, int $limit): array;

    public function existsRecentForRule(int $ruleId, \DateTimeImmutable $since): bool;

    /**
     * Whether the rule matched another article of the story the article belongs to (false without a story).
     */
    public function existsForRuleInStory(int $ruleId, int $articleId): bool;

    public function save(NotificationLog $log, bool $flush = false): void;

    public function flush(): void;

    /**
     * @return array<int, array{count: int, lastTriggeredAt: \DateTimeImmutable|null}>
     */
    public function getMatchStatsByAlertRule(): array;

    public function countSentSince(\DateTimeImmutable $since): int;
}
