<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\Article\Entity\Article;
use App\Notification\Entity\AlertRule;
use App\Notification\ValueObject\EvaluationResult;

interface NotificationDispatchServiceInterface
{
    /**
     * @param list<string> $matchedKeywords
     */
    public function dispatch(
        AlertRule $rule,
        Article $article,
        array $matchedKeywords,
        ?EvaluationResult $evaluation = null,
    ): void;

    /**
     * Whether the rule already matched another article of the article's story, so one story raises one alert.
     */
    public function hasStoryMatch(AlertRule $rule, Article $article): bool;
}
