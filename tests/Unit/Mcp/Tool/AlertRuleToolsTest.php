<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Tool;

use App\Mcp\McpCaller;
use App\Mcp\McpJson;
use App\Mcp\Tool\AlertRuleTools;
use App\Notification\Entity\AlertRule;
use App\Notification\Repository\AlertRuleRepositoryInterface;
use App\Notification\ValueObject\AlertRuleInput;
use App\Notification\ValueObject\AlertRuleType;
use App\Notification\ValueObject\AlertUrgency;
use App\User\Entity\User;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

#[CoversClass(AlertRuleTools::class)]
#[UsesClass(McpCaller::class)]
#[UsesClass(McpJson::class)]
#[UsesClass(AlertRuleInput::class)]
final class AlertRuleToolsTest extends TestCase
{
    private User $user;

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->user = new User('mcp@example.com', 'hashed');
        $this->now = new \DateTimeImmutable('2026-12-03T10:00:00+00:00');
    }

    public function testListNeedsATokenUser(): void
    {
        $rules = $this->createMock(AlertRuleRepositoryInterface::class);
        $rules->expects(self::never())->method('findByUser');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('An API token is required.');

        $this->tools(signedIn: false, rules: $rules)->listAlertRules();
    }

    public function testCreateNeedsATokenUser(): void
    {
        $rules = $this->createMock(AlertRuleRepositoryInterface::class);
        $rules->expects(self::never())->method('save');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('An API token is required.');

        $this->tools(signedIn: false, rules: $rules)->createAlertRule('X', ['a']);
    }

    public function testListShowsOnlyTheRulesOfTheCaller(): void
    {
        $first = $this->rule(3, 'Chips', AlertRuleType::Both, ['tsmc', 'asml'], 8, 15, 'Fabs matter');
        $first->setUrgency(AlertUrgency::High);
        $first->setCategories(['tech']);
        $second = $this->rule(4, 'Plain', AlertRuleType::Keyword, ['x'], 5, 60, null);
        $second->setEnabled(false);
        $rules = $this->createMock(AlertRuleRepositoryInterface::class);
        $rules->expects(self::once())->method('findByUser')->with($this->user)->willReturn([$first, $second]);
        $rules->expects(self::never())->method('findAll');

        $text = $this->text($this->tools(rules: $rules)->listAlertRules());

        self::assertSame(
            '[{"id":3,"name":"Chips","enabled":true,"type":"both","keywords":["tsmc","asml"],"categories":["tech"],"urgency":"high","severityThreshold":8,"cooldownMinutes":15,"contextPrompt":"Fabs matter"},'
            . '{"id":4,"name":"Plain","enabled":false,"type":"keyword","keywords":["x"],"categories":[],"urgency":"medium","severityThreshold":5,"cooldownMinutes":60,"contextPrompt":null}]',
            $text,
        );
    }

    public function testListWithoutRulesIsAnEmptyList(): void
    {
        $rules = $this->createStub(AlertRuleRepositoryInterface::class);
        $rules->method('findByUser')->willReturn([]);

        self::assertSame('[]', $this->text($this->tools(rules: $rules)->listAlertRules()));
    }

    public function testCreateWithDefaultsMakesAKeywordRuleOfTheCaller(): void
    {
        $rules = $this->createMock(AlertRuleRepositoryInterface::class);
        $rules->expects(self::once())->method('findByNameAndUser')->with('Chips', $this->user)->willReturn(null);
        $rules->expects(self::once())->method('save')->willReturnCallback(function (AlertRule $rule, bool $flush): void {
            self::assertTrue($flush);
            self::assertSame($this->user, $rule->getUser());
            self::assertSame($this->now, $rule->getCreatedAt());
            new \ReflectionProperty(AlertRule::class, 'id')->setValue($rule, 11);
        });

        $text = $this->text($this->tools(rules: $rules)->createAlertRule('  Chips ', ['tsmc', ' asml ', '', 5, null]));

        self::assertSame(
            '{"id":11,"name":"Chips","enabled":true,"type":"keyword","keywords":["tsmc","asml"],"categories":[],"urgency":"medium","severityThreshold":5,"cooldownMinutes":60,"contextPrompt":null}',
            $text,
        );
    }

    public function testCreateAnAiRuleWithEveryOption(): void
    {
        $rules = $this->createMock(AlertRuleRepositoryInterface::class);
        $rules->method('findByNameAndUser')->willReturn(null);
        $rules->expects(self::once())->method('save')->willReturnCallback(function (AlertRule $rule): void {
            self::assertSame(AlertRuleType::Both, $rule->getType());
            new \ReflectionProperty(AlertRule::class, 'id')->setValue($rule, 12);
        });

        $text = $this->text($this->tools(rules: $rules)->createAlertRule('Quakes', ['earthquake'], 'both', 9, ' Only big ones ', 'high', 5));

        self::assertSame(
            '{"id":12,"name":"Quakes","enabled":true,"type":"both","keywords":["earthquake"],"categories":[],"urgency":"high","severityThreshold":9,"cooldownMinutes":5,"contextPrompt":"Only big ones"}',
            $text,
        );
    }

    /**
     * @return iterable<string, array{string, string, array<mixed>, string, int, int}>
     */
    public static function invalid(): iterable
    {
        yield 'blank name' => ['Name is required.', '  ', ['a'], 'keyword', 5, 60];
        yield 'long name' => ['The name may have at most 255 characters.', str_repeat('a', 256), ['a'], 'keyword', 5, 60];
        yield 'unknown type' => ['Invalid alert type.', 'X', ['a'], 'sms', 5, 60];
        yield 'severity too low' => ['The minimum severity must be between 1 and 10.', 'X', ['a'], 'both', 0, 60];
        yield 'severity too high' => ['The minimum severity must be between 1 and 10.', 'X', ['a'], 'both', 11, 60];
        yield 'cooldown' => ['The cooldown must be at least one minute.', 'X', ['a'], 'keyword', 5, 0];
        yield 'no keywords' => ['Give at least one keyword: a rule without keywords never matches.', 'X', [], 'keyword', 5, 60];
        yield 'only blank keywords' => ['Give at least one keyword: a rule without keywords never matches.', 'X', [' ', ''], 'keyword', 5, 60];
        yield 'only non-string keywords' => ['Give at least one keyword: a rule without keywords never matches.', 'X', [1, null], 'keyword', 5, 60];
    }

    /**
     * @param array<mixed> $keywords
     */
    #[DataProvider('invalid')]
    public function testInvalidInputIsAToolErrorAndNothingIsSaved(string $message, string $name, array $keywords, string $type, int $severity, int $cooldown): void
    {
        $rules = $this->createMock(AlertRuleRepositoryInterface::class);
        $rules->expects(self::never())->method('findByNameAndUser');
        $rules->expects(self::never())->method('save');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->tools(rules: $rules)->createAlertRule($name, $keywords, $type, $severity, '', 'medium', $cooldown);
    }

    public function testAnExistingNameOfTheSameUserIsRefused(): void
    {
        $existing = $this->rule(8, 'Chips', AlertRuleType::Keyword, ['a'], 5, 60, null);
        $rules = $this->createMock(AlertRuleRepositoryInterface::class);
        $rules->expects(self::once())->method('findByNameAndUser')->with('Chips', $this->user)->willReturn($existing);
        $rules->expects(self::never())->method('save');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('There is already an alert rule named "Chips" (id 8).');

        $this->tools(rules: $rules)->createAlertRule('Chips', ['tsmc']);
    }

    private function tools(
        bool $signedIn = true,
        ?AlertRuleRepositoryInterface $rules = null,
    ): AlertRuleTools {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($signedIn ? $this->user : null);
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($this->now);

        return new AlertRuleTools(
            new McpCaller($security),
            $rules ?? $this->createStub(AlertRuleRepositoryInterface::class),
            $clock,
        );
    }

    /**
     * @param list<string> $keywords
     */
    private function rule(int $id, string $name, AlertRuleType $type, array $keywords, int $severity, int $cooldown, ?string $context): AlertRule
    {
        $rule = new AlertRule($name, $type, $this->user, $this->now);
        $rule->setKeywords($keywords);
        $rule->setSeverityThreshold($severity);
        $rule->setCooldownMinutes($cooldown);
        $rule->setContextPrompt($context);
        new \ReflectionProperty(AlertRule::class, 'id')->setValue($rule, $id);

        return $rule;
    }

    private function text(TextContent $content): string
    {
        self::assertIsString($content->text);

        return $content->text;
    }
}
