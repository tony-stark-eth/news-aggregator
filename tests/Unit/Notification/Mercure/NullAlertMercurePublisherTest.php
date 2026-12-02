<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\Mercure;

use App\Article\Entity\Article;
use App\Notification\Entity\AlertRule;
use App\Notification\Mercure\NullAlertMercurePublisher;
use App\Notification\ValueObject\AlertRuleType;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NullAlertMercurePublisher::class)]
final class NullAlertMercurePublisherTest extends TestCase
{
    public function testPublishDoesNothing(): void
    {
        $this->expectNotToPerformAssertions();
        $now = new \DateTimeImmutable();
        $rule = new AlertRule('Rule', AlertRuleType::Keyword, new User('a@example.com', 'x'), $now);
        $source = new Source('Src', 'https://example.com/feed', new Category('Tech', 'tech', 10, '#3B82F6'), $now);

        $publisher = new NullAlertMercurePublisher();
        $publisher->publishAlertMatch($rule, new Article('T', 'https://example.com/1', $source, $now));
    }
}
