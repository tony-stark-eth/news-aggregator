<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Mcp\McpCaller;
use App\Mcp\McpJson;
use App\Notification\Entity\AlertRule;
use App\Notification\Exception\InvalidAlertRuleException;
use App\Notification\Repository\AlertRuleRepositoryInterface;
use App\Notification\ValueObject\AlertRuleInput;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\ToolAnnotations;
use Psr\Clock\ClockInterface;

/**
 * The caller's alert rules: list them and create keyword rules, optionally with the AI check, under the same
 * validation as the form (`AlertRuleInput`). Rules of other users are neither listed nor reachable.
 */
final readonly class AlertRuleTools
{
    public function __construct(
        private McpCaller $caller,
        private AlertRuleRepositoryInterface $alertRuleRepository,
        private ClockInterface $clock,
    ) {
    }

    #[McpTool(
        name: 'list_alert_rules',
        title: 'List alert rules',
        description: 'The user\'s alert rules: id, name, enabled, type (keyword: every keyword match notifies; both or ai: the AI rates each match and only those at or above severityThreshold notify), keywords, categories (empty: all), urgency, severityThreshold, cooldownMinutes and contextPrompt.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function listAlertRules(): TextContent
    {
        return McpJson::text(array_map($this->rule(...), $this->alertRuleRepository->findByUser($this->caller->user())));
    }

    /**
     * @param array<mixed> $keywords
     */
    #[McpTool(
        name: 'create_alert_rule',
        title: 'Create an alert rule',
        description: 'Creates an alert rule for the user: an article whose title, summary or text contains one of the keywords (case does not matter) notifies them. With type "both" the AI first rates each match from 1 to 10 and only matches at or above severityThreshold notify; contextPrompt tells the AI what matters. Returns the new rule.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
    )]
    public function createAlertRule(
        #[Schema(description: 'A short name, unique among the user\'s rules.', minLength: 1, maxLength: AlertRuleInput::MAX_NAME_LENGTH)]
        string $name,
        #[Schema(description: 'Words or phrases; one match is enough.', items: [
            'type' => 'string',
        ], minItems: 1)]
        array $keywords,
        #[Schema(description: 'keyword: notify on every match; both: only on matches the AI rates as severe.', enum: ['keyword', 'both'])]
        string $type = 'keyword',
        #[Schema(description: 'For type "both": the lowest AI rating that notifies, 1 (minor) to 10 (critical).', minimum: AlertRuleInput::MIN_SEVERITY, maximum: AlertRuleInput::MAX_SEVERITY)]
        int $severityThreshold = AlertRuleInput::DEFAULT_SEVERITY,
        #[Schema(description: 'For type "both": what matters to the user, sent to the AI with each match.')]
        string $contextPrompt = '',
        #[Schema(description: 'How the notification is shown.', enum: ['low', 'medium', 'high'])]
        string $urgency = 'medium',
        #[Schema(description: 'Minutes the rule stays quiet after it notified.', minimum: 1)]
        int $cooldownMinutes = AlertRuleInput::DEFAULT_COOLDOWN_MINUTES,
    ): TextContent {
        $user = $this->caller->user();

        try {
            $input = AlertRuleInput::create(
                $name,
                $type,
                array_values(array_filter($keywords, \is_string(...))),
                $urgency,
                $severityThreshold,
                $cooldownMinutes,
                $contextPrompt,
            );
        } catch (InvalidAlertRuleException $exception) {
            throw new ToolCallException($exception->getMessage(), previous: $exception);
        }

        if ($input->keywords === []) {
            throw new ToolCallException('Give at least one keyword: a rule without keywords never matches.');
        }

        $existing = $this->alertRuleRepository->findByNameAndUser($input->name, $user);
        if ($existing instanceof AlertRule) {
            throw new ToolCallException(\sprintf('There is already an alert rule named "%s" (id %d).', $input->name, (int) $existing->getId()));
        }

        $rule = new AlertRule($input->name, $input->type, $user, $this->clock->now());
        $input->applyTo($rule);
        $this->alertRuleRepository->save($rule, flush: true);

        return McpJson::text($this->rule($rule));
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(AlertRule $rule): array
    {
        return [
            'id' => (int) $rule->getId(),
            'name' => $rule->getName(),
            'enabled' => $rule->isEnabled(),
            'type' => $rule->getType()->value,
            'keywords' => $rule->getKeywords(),
            'categories' => $rule->getCategories(),
            'urgency' => $rule->getUrgency()->value,
            'severityThreshold' => $rule->getSeverityThreshold(),
            'cooldownMinutes' => $rule->getCooldownMinutes(),
            'contextPrompt' => $rule->getContextPrompt(),
        ];
    }
}
