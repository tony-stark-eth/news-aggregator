<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\Mercure;

use App\Article\Entity\Article;
use App\Notification\Entity\AlertRule;
use App\Notification\Mercure\AlertMercurePublisher;
use App\Notification\ValueObject\AlertRuleType;
use App\Notification\ValueObject\AlertUrgency;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(AlertMercurePublisher::class)]
#[UsesClass(AlertUrgency::class)]
final class AlertMercurePublisherTest extends TestCase
{
    public function testPublishesAlertPayloadOnAlertsTopic(): void
    {
        $article = $this->article(7);
        $rule = $this->rule();
        $rule->setUrgency(AlertUrgency::High);

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->expects(self::once())
            ->method('generate')
            ->with('app_search', [
                'q' => 'Bitcoin hits record',
            ])
            ->willReturn('/search?q=Bitcoin+hits+record');

        $hub = $this->createMock(HubInterface::class);
        $hub->expects(self::once())
            ->method('publish')
            ->with(self::callback(static function (Update $update): bool {
                // Only the owner of the rule subscribes to its matches
                self::assertSame(['/alerts/42'], $update->getTopics());
                self::assertFalse($update->isPrivate());
                self::assertSame([
                    'type' => 'alert',
                    'rule' => 'Crypto',
                    'urgency' => 'high',
                    'articleId' => 7,
                    'title' => 'Bitcoin hits record',
                    'url' => '/search?q=Bitcoin+hits+record',
                ], json_decode($update->getData(), true));

                return true;
            }));

        new AlertMercurePublisher($hub, $urlGenerator, new NullLogger())->publishAlertMatch($rule, $article);
    }

    public function testSkipsArticleWithoutId(): void
    {
        $hub = $this->createMock(HubInterface::class);
        $hub->expects(self::never())->method('publish');

        new AlertMercurePublisher($hub, $this->createStub(UrlGeneratorInterface::class), new NullLogger())
            ->publishAlertMatch($this->rule(), $this->article(null));
    }

    public function testHubFailureIsLoggedNotThrown(): void
    {
        $hub = $this->createMock(HubInterface::class);
        $hub->method('publish')->willThrowException(new \RuntimeException('hub down'));
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/search');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with(self::stringContains('alert publish failed'), [
                'id' => 3,
                'error' => 'hub down',
            ]);

        new AlertMercurePublisher($hub, $urlGenerator, $logger)->publishAlertMatch($this->rule(), $this->article(3));
    }

    private function rule(): AlertRule
    {
        $user = new User('a@example.com', 'x');
        new \ReflectionProperty(User::class, 'id')->setValue($user, 42);

        return new AlertRule('Crypto', AlertRuleType::Keyword, $user, new \DateTimeImmutable());
    }

    private function article(?int $id): Article
    {
        $now = new \DateTimeImmutable();
        $source = new Source('Src', 'https://example.com/feed', new Category('Tech', 'tech', 10, '#3B82F6'), $now);
        $article = new Article('Bitcoin hits record', 'https://example.com/1', $source, $now);
        if ($id !== null) {
            $property = new \ReflectionProperty(Article::class, 'id');
            $property->setValue($article, $id);
        }

        return $article;
    }
}
