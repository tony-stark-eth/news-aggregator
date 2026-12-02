<?php

declare(strict_types=1);

namespace App\Shared\AI\Service;

/**
 * Whether AI calls can succeed at all. Without an API key every model of the failover chain fails, so jobs that
 * exist only for AI (enrichment without full text, embeddings) are not queued.
 */
interface AiAvailabilityInterface
{
    public function isAvailable(): bool;
}
