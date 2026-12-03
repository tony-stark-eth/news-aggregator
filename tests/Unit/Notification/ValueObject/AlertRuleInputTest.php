<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\ValueObject;

use App\Notification\Entity\AlertRule;
use App\Notification\Exception\InvalidAlertRuleException;
use App\Notification\ValueObject\AlertRuleInput;
use App\Notification\ValueObject\AlertRuleType;
use App\Notification\ValueObject\AlertUrgency;
use App\User\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\ParameterBag;

#[CoversClass(AlertRuleInput::class)]
final class AlertRuleInputTest extends TestCase
{
    public function testAValidRuleKeepsEveryField(): void
    {
        $input = AlertRuleInput::create('  Chips  ', 'both', ['a', 'b'], 'high', 7, 15, '  Care about fabs  ');

        self::assertSame('Chips', $input->name);
        self::assertSame(AlertRuleType::Both, $input->type);
        self::assertSame(['a', 'b'], $input->keywords);
        self::assertSame(AlertUrgency::High, $input->urgency);
        self::assertSame(7, $input->severityThreshold);
        self::assertSame(15, $input->cooldownMinutes);
        self::assertSame('Care about fabs', $input->contextPrompt);
    }

    /**
     * @return iterable<string, array{string, string, int, int, string}>
     */
    public static function invalid(): iterable
    {
        yield 'empty name' => ['Name is required.', '', 5, 60, 'keyword'];
        yield 'blank name' => ['Name is required.', "  \t ", 5, 60, 'keyword'];
        yield 'long name' => ['The name may have at most 255 characters.', str_repeat('ä', 256), 5, 60, 'keyword'];
        yield 'unknown type' => ['Invalid alert type.', 'x', 5, 60, 'nope'];
        yield 'empty type' => ['Invalid alert type.', 'x', 5, 60, ''];
        yield 'severity 0' => ['The minimum severity must be between 1 and 10.', 'x', 0, 60, 'keyword'];
        yield 'severity 11' => ['The minimum severity must be between 1 and 10.', 'x', 11, 60, 'keyword'];
        yield 'negative severity' => ['The minimum severity must be between 1 and 10.', 'x', -3, 60, 'keyword'];
        yield 'cooldown 0' => ['The cooldown must be at least one minute.', 'x', 5, 0, 'keyword'];
        yield 'negative cooldown' => ['The cooldown must be at least one minute.', 'x', 5, -1, 'keyword'];
    }

    #[DataProvider('invalid')]
    public function testInvalidInputNamesTheProblem(string $message, string $name, int $severity, int $cooldown, string $type): void
    {
        $this->expectException(InvalidAlertRuleException::class);
        $this->expectExceptionMessageIsOrContains($message);

        AlertRuleInput::create($name, $type, ['a'], 'medium', $severity, $cooldown, '');
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function validSeverities(): iterable
    {
        yield 'lowest' => [1];
        yield 'highest' => [10];
    }

    #[DataProvider('validSeverities')]
    public function testSeverityBoundsAreInclusive(int $severity): void
    {
        self::assertSame($severity, AlertRuleInput::create('x', 'keyword', [], 'medium', $severity, 1, '')->severityThreshold);
    }

    public function testACooldownOfOneMinuteIsFine(): void
    {
        self::assertSame(1, AlertRuleInput::create('x', 'keyword', [], 'medium', 5, 1, '')->cooldownMinutes);
    }

    public function testANameOf255MultibyteCharactersIsFine(): void
    {
        $name = str_repeat('ä', 255);

        self::assertSame($name, AlertRuleInput::create($name, 'keyword', [], 'medium', 5, 60, '')->name);
    }

    public function testTheNameIsTrimmedBeforeItsLengthIsChecked(): void
    {
        $name = str_repeat('a', 255);

        self::assertSame($name, AlertRuleInput::create('  ' . $name . ' ', 'keyword', [], 'medium', 5, 60, '')->name);
    }

    /**
     * @return iterable<string, array{string, AlertRuleType}>
     */
    public static function types(): iterable
    {
        yield 'keyword' => ['keyword', AlertRuleType::Keyword];
        yield 'ai' => ['ai', AlertRuleType::Ai];
        yield 'both' => ['both', AlertRuleType::Both];
    }

    #[DataProvider('types')]
    public function testEveryKnownTypeIsAccepted(string $type, AlertRuleType $expected): void
    {
        self::assertSame($expected, AlertRuleInput::create('x', $type, [], 'medium', 5, 60, '')->type);
    }

    /**
     * @return iterable<string, array{string, AlertUrgency}>
     */
    public static function urgencies(): iterable
    {
        yield 'low' => ['low', AlertUrgency::Low];
        yield 'high' => ['high', AlertUrgency::High];
        yield 'medium' => ['medium', AlertUrgency::Medium];
        yield 'unknown' => ['urgent', AlertUrgency::Medium];
        yield 'empty' => ['', AlertUrgency::Medium];
    }

    #[DataProvider('urgencies')]
    public function testAnUnknownUrgencyFallsBackToMedium(string $urgency, AlertUrgency $expected): void
    {
        self::assertSame($expected, AlertRuleInput::create('x', 'keyword', [], $urgency, 5, 60, '')->urgency);
    }

    public function testAnEmptyContextIsNone(): void
    {
        self::assertNull(AlertRuleInput::create('x', 'keyword', [], 'medium', 5, 60, '')->contextPrompt);
        self::assertNull(AlertRuleInput::create('x', 'keyword', [], 'medium', 5, 60, " \n ")->contextPrompt);
    }

    public function testKeywordsAreTrimmedAndEmptyOnesDropped(): void
    {
        $input = AlertRuleInput::create('x', 'keyword', [' a ', '', '   ', 'b c'], 'medium', 5, 60, '');

        self::assertSame(['a', 'b c'], $input->keywords);
    }

    public function testTheFormSplitsKeywordsAtCommas(): void
    {
        $input = AlertRuleInput::fromForm(new ParameterBag([
            'name' => 'Rule',
            'type' => 'ai',
            'keywords' => 'foo, bar ,, baz',
            'urgency' => 'low',
            'severity_threshold' => '8',
            'cooldown_minutes' => '30',
            'context_prompt' => 'Why',
        ]));

        self::assertSame('Rule', $input->name);
        self::assertSame(AlertRuleType::Ai, $input->type);
        self::assertSame(['foo', 'bar', 'baz'], $input->keywords);
        self::assertSame(AlertUrgency::Low, $input->urgency);
        self::assertSame(8, $input->severityThreshold);
        self::assertSame(30, $input->cooldownMinutes);
        self::assertSame('Why', $input->contextPrompt);
    }

    public function testEmptyNumberFieldsTakeTheDefaults(): void
    {
        foreach (['', '  '] as $empty) {
            $input = AlertRuleInput::fromForm(new ParameterBag([
                'name' => 'Rule',
                'type' => 'keyword',
                'severity_threshold' => $empty,
                'cooldown_minutes' => $empty,
            ]));

            self::assertSame(5, $input->severityThreshold);
            self::assertSame(60, $input->cooldownMinutes);
        }
    }

    public function testMissingNumberFieldsTakeTheDefaults(): void
    {
        $input = AlertRuleInput::fromForm(new ParameterBag([
            'name' => 'Rule',
            'type' => 'keyword',
        ]));

        self::assertSame(AlertRuleInput::DEFAULT_SEVERITY, $input->severityThreshold);
        self::assertSame(AlertRuleInput::DEFAULT_COOLDOWN_MINUTES, $input->cooldownMinutes);
        self::assertSame([], $input->keywords);
        self::assertSame(AlertUrgency::Medium, $input->urgency);
        self::assertNull($input->contextPrompt);
    }

    public function testANonNumericSeverityIsRefused(): void
    {
        $this->expectException(InvalidAlertRuleException::class);
        $this->expectExceptionMessageIsOrContains('The minimum severity must be between 1 and 10.');

        AlertRuleInput::fromForm(new ParameterBag([
            'name' => 'Rule',
            'type' => 'keyword',
            'severity_threshold' => 'high',
        ]));
    }

    public function testANonNumericCooldownIsRefused(): void
    {
        $this->expectException(InvalidAlertRuleException::class);
        $this->expectExceptionMessageIsOrContains('The cooldown must be at least one minute.');

        AlertRuleInput::fromForm(new ParameterBag([
            'name' => 'Rule',
            'type' => 'keyword',
            'cooldown_minutes' => 'soon',
        ]));
    }

    public function testApplyToSetsEveryField(): void
    {
        $rule = new AlertRule('Old', AlertRuleType::Keyword, new User('a@example.com', 'hashed'), new \DateTimeImmutable());
        $input = AlertRuleInput::create('New', 'both', ['x', 'y'], 'high', 9, 5, 'Context');

        $input->applyTo($rule);

        self::assertSame('New', $rule->getName());
        self::assertSame(AlertRuleType::Both, $rule->getType());
        self::assertSame(['x', 'y'], $rule->getKeywords());
        self::assertSame(AlertUrgency::High, $rule->getUrgency());
        self::assertSame(9, $rule->getSeverityThreshold());
        self::assertSame(5, $rule->getCooldownMinutes());
        self::assertSame('Context', $rule->getContextPrompt());
    }

    public function testApplyToClearsAnOldContext(): void
    {
        $rule = new AlertRule('Old', AlertRuleType::Ai, new User('a@example.com', 'hashed'), new \DateTimeImmutable());
        $rule->setContextPrompt('Before');

        AlertRuleInput::create('New', 'keyword', [], 'medium', 5, 60, '')->applyTo($rule);

        self::assertNull($rule->getContextPrompt());
    }
}
