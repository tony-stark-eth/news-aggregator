<?php

declare(strict_types=1);

namespace App\Notification\Exception;

/**
 * An alert rule input that the form and the MCP tool `create_alert_rule` both refuse; the message is shown as is.
 */
final class InvalidAlertRuleException extends \InvalidArgumentException
{
}
