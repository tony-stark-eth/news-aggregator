<?php

declare(strict_types=1);

namespace App\User\Service;

use App\User\Entity\User;

/**
 * Story read state in the web app: opening a story's article, or "Mark story read" on the story page, marks every
 * member the user can see. API writes (Fever, Google Reader, MCP) stay per item.
 */
interface StoryReadMarkerInterface
{
    /**
     * Marks the members of the story that the user's mute rules leave visible as read. Returns how many were unread.
     */
    public function markRead(User $user, int $clusterId): int;
}
