<?php

declare(strict_types=1);

namespace App\Source\Message;

/**
 * Sent by the fetch schedule every minute: queue a fetch for every source that is due (#274).
 */
final readonly class DispatchDueSourcesMessage
{
}
