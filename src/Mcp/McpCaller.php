<?php

declare(strict_types=1);

namespace App\Mcp;

use App\User\Entity\User;
use Mcp\Exception\ToolCallException;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * The user of the API token that called a tool (firewall `mcp`); every tool works on this user's view and state.
 */
final readonly class McpCaller
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function user(): User
    {
        $user = $this->security->getUser();
        if (! $user instanceof User) {
            throw new ToolCallException('An API token is required.');
        }

        return $user;
    }
}
