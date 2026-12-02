<?php

declare(strict_types=1);

namespace App\Source\Dto;

/**
 * One feed of an OPML file and what an import would do with it.
 */
final readonly class OpmlFeedPreviewDto
{
    public const string STATUS_NEW = 'new';

    public const string STATUS_EXISTING = 'existing';

    public const string STATUS_REPEATED = 'repeated';

    /**
     * @param self::STATUS_* $status
     */
    public function __construct(
        public string $name,
        public string $feedUrl,
        public string $category,
        public string $status,
    ) {
    }

    public function isNew(): bool
    {
        return $this->status === self::STATUS_NEW;
    }
}
