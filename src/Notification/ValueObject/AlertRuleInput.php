<?php

declare(strict_types=1);

namespace App\Notification\ValueObject;

use App\Notification\Entity\AlertRule;
use App\Notification\Exception\InvalidAlertRuleException;
use Symfony\Component\HttpFoundation\ParameterBag;

/**
 * The fields of an alert rule as the form (`alert/_form.html.twig`) and the MCP tool `create_alert_rule` send them,
 * checked once for both: a name, a known type, severity 1 to 10, a cooldown of at least a minute. An unknown urgency
 * falls back to medium, an empty context prompt to none.
 */
final readonly class AlertRuleInput
{
    public const int MAX_NAME_LENGTH = 255;

    public const int MIN_SEVERITY = 1;

    public const int MAX_SEVERITY = 10;

    public const int DEFAULT_SEVERITY = 5;

    public const int DEFAULT_COOLDOWN_MINUTES = 60;

    /**
     * @param list<string> $keywords
     */
    private function __construct(
        public string $name,
        public AlertRuleType $type,
        public array $keywords,
        public AlertUrgency $urgency,
        public int $severityThreshold,
        public int $cooldownMinutes,
        public ?string $contextPrompt,
    ) {
    }

    /**
     * @param list<string> $keywords
     *
     * @throws InvalidAlertRuleException
     */
    public static function create(
        string $name,
        string $type,
        array $keywords,
        string $urgency,
        int $severityThreshold,
        int $cooldownMinutes,
        string $contextPrompt,
    ): self {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidAlertRuleException('Name is required.');
        }

        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new InvalidAlertRuleException(\sprintf('The name may have at most %d characters.', self::MAX_NAME_LENGTH));
        }

        $ruleType = AlertRuleType::tryFrom($type);
        if ($ruleType === null) {
            throw new InvalidAlertRuleException('Invalid alert type.');
        }

        if ($severityThreshold < self::MIN_SEVERITY || $severityThreshold > self::MAX_SEVERITY) {
            throw new InvalidAlertRuleException(\sprintf('The minimum severity must be between %d and %d.', self::MIN_SEVERITY, self::MAX_SEVERITY));
        }

        if ($cooldownMinutes < 1) {
            throw new InvalidAlertRuleException('The cooldown must be at least one minute.');
        }

        $contextPrompt = trim($contextPrompt);

        return new self(
            $name,
            $ruleType,
            self::cleanKeywords($keywords),
            AlertUrgency::tryFrom($urgency) ?? AlertUrgency::Medium,
            $severityThreshold,
            $cooldownMinutes,
            $contextPrompt === '' ? null : $contextPrompt,
        );
    }

    /**
     * The fields of `alert/_form.html.twig`: keywords separated by commas, an empty number field takes the default.
     *
     * @throws InvalidAlertRuleException
     */
    public static function fromForm(ParameterBag $form): self
    {
        return self::create(
            $form->getString('name'),
            $form->getString('type'),
            explode(',', $form->getString('keywords')),
            $form->getString('urgency'),
            self::number($form->getString('severity_threshold'), self::DEFAULT_SEVERITY),
            self::number($form->getString('cooldown_minutes'), self::DEFAULT_COOLDOWN_MINUTES),
            $form->getString('context_prompt'),
        );
    }

    public function applyTo(AlertRule $rule): void
    {
        $rule->setName($this->name);
        $rule->setType($this->type);
        $rule->setKeywords($this->keywords);
        $rule->setUrgency($this->urgency);
        $rule->setSeverityThreshold($this->severityThreshold);
        $rule->setCooldownMinutes($this->cooldownMinutes);
        $rule->setContextPrompt($this->contextPrompt);
    }

    private static function number(string $value, int $default): int
    {
        return trim($value) === '' ? $default : (int) $value;
    }

    /**
     * @param list<string> $keywords
     *
     * @return list<string>
     */
    private static function cleanKeywords(array $keywords): array
    {
        return array_values(array_filter(array_map(trim(...), $keywords), static fn (string $keyword): bool => $keyword !== ''));
    }
}
