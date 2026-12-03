<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Tool;

use App\Article\Entity\Article;
use App\Mcp\McpArticle;
use App\Mcp\McpCaller;
use App\Mcp\McpJson;
use App\Mcp\Tool\AlertMatchTools;
use App\Notification\Entity\AlertRule;
use App\Notification\Entity\NotificationLog;
use App\Notification\Repository\NotificationLogRepositoryInterface;
use App\Notification\ValueObject\AlertRuleType;
use App\Notification\ValueObject\DeliveryStatus;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

#[CoversClass(AlertMatchTools::class)]
#[UsesClass(McpCaller::class)]
#[UsesClass(McpJson::class)]
#[UsesClass(McpArticle::class)]
final class AlertMatchToolsTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        $this->user = new User('mcp@example.com', 'hashed');
    }

    public function testNeedsATokenUser(): void
    {
        $logs = $this->createMock(NotificationLogRepositoryInterface::class);
        $logs->expects(self::never())->method('findRecentForUser');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('An API token is required.');

        $this->tools($logs, signedIn: false)->recentAlertMatches();
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function limits(): iterable
    {
        yield 'default' => [-1, 20];
        yield 'zero' => [0, 1];
        yield 'negative' => [-5, 1];
        yield 'one' => [1, 1];
        yield 'max' => [50, 50];
        yield 'above max' => [51, 50];
        yield 'huge' => [1000, 50];
    }

    #[DataProvider('limits')]
    public function testTheLimitIsClampedToOneToFifty(int $given, int $expected): void
    {
        $logs = $this->createMock(NotificationLogRepositoryInterface::class);
        $logs->expects(self::once())->method('findRecentForUser')->with($this->user, $expected)->willReturn([]);

        $tools = $this->tools($logs);
        $result = $given === -1 ? $tools->recentAlertMatches() : $tools->recentAlertMatches($given);

        self::assertSame('[]', $this->text($result));
    }

    public function testMatchesAreListedWithRuleDeliveryAndArticle(): void
    {
        $plain = $this->match(7, 3, 'Chips', 'keyword', 12, '2026-12-03T09:30:00+00:00');
        $plain->setDeliveryStatus(DeliveryStatus::Skipped);
        $ai = $this->match(8, 4, 'Quakes', 'both', 13, '2026-12-02T08:00:00+00:00');
        $ai->setAiSeverity(9);
        $ai->setAiExplanation('A big one.');
        $logs = $this->createMock(NotificationLogRepositoryInterface::class);
        $logs->expects(self::once())->method('findRecentForUser')->with($this->user, 20)->willReturn([$plain, $ai]);

        $text = $this->text($this->tools($logs)->recentAlertMatches());

        $article = static fn (int $id): string => \sprintf('{"id":%d,"title":"Title %d","source":"Source","category":"tech","published":"2026-12-01T00:00:00+00:00","url":"https://example.com/%d","summary":null,"keywords":[],"sentiment":null}', $id, $id, $id);
        self::assertSame(
            '[{"id":7,"matchedAt":"2026-12-03T09:30:00+00:00","rule":{"id":3,"name":"Chips"},"matchType":"keyword","delivery":"skipped","aiSeverity":null,"aiExplanation":null,"article":' . $article(12) . '},'
            . '{"id":8,"matchedAt":"2026-12-02T08:00:00+00:00","rule":{"id":4,"name":"Quakes"},"matchType":"both","delivery":"sent","aiSeverity":9,"aiExplanation":"A big one.","article":' . $article(13) . '}]',
            $text,
        );
    }

    private function tools(NotificationLogRepositoryInterface $logs, bool $signedIn = true): AlertMatchTools
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($signedIn ? $this->user : null);

        return new AlertMatchTools(new McpCaller($security), $logs);
    }

    private function match(int $id, int $ruleId, string $ruleName, string $type, int $articleId, string $at): NotificationLog
    {
        $now = new \DateTimeImmutable($at);
        $rule = new AlertRule($ruleName, AlertRuleType::Keyword, $this->user, $now);
        new \ReflectionProperty(AlertRule::class, 'id')->setValue($rule, $ruleId);
        $category = new Category('Tech', 'tech', 1, '#000000');
        $article = new Article('Title ' . $articleId, 'https://example.com/' . $articleId, new Source('Source', 'https://example.com/feed', $category, $now), new \DateTimeImmutable('2026-12-01T00:00:00+00:00'));
        $article->setCategory($category);
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $articleId);
        $log = new NotificationLog($rule, $article, $type, true, $now);
        new \ReflectionProperty(NotificationLog::class, 'id')->setValue($log, $id);

        return $log;
    }

    private function text(TextContent $content): string
    {
        self::assertIsString($content->text);

        return $content->text;
    }
}
