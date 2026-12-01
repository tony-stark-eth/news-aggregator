<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Reads the request a MockPlatformFactory closure receives. The mock platform
 * hands the closure the payload after contract conversion (an array with a
 * "messages" list), not the MessageBag the service passed in.
 */
final class MockPayload
{
    /**
     * Text of the last user message, or '' when the payload has none.
     */
    public static function userPrompt(mixed $payload): string
    {
        if (! \is_array($payload) || ! \is_array($payload['messages'] ?? null)) {
            return '';
        }

        foreach (array_reverse($payload['messages']) as $message) {
            if (\is_array($message) && ($message['role'] ?? null) === 'user' && \is_string($message['content'] ?? null)) {
                return $message['content'];
            }
        }

        return '';
    }
}
