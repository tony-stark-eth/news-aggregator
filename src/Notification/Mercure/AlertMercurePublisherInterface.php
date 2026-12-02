<?php

declare(strict_types=1);

namespace App\Notification\Mercure;

use App\Article\Entity\Article;
use App\Notification\Entity\AlertRule;

interface AlertMercurePublisherInterface
{
    public function publishAlertMatch(AlertRule $rule, Article $article): void;
}
