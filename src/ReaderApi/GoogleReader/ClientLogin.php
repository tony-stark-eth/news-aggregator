<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use App\User\Entity\User;
use App\User\Security\ApiTokenHandler;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Google Reader's sign-in: the password is one of the user's API tokens and the email must be that token's user.
 * The token goes through ApiTokenHandler, which also records its use.
 */
final readonly class ClientLogin
{
    public function __construct(
        private ApiTokenHandler $tokenHandler,
    ) {
    }

    public function check(string $email, #[\SensitiveParameter] string $password): bool
    {
        try {
            $user = $this->tokenHandler->getUserBadgeFrom($password)->getUser();
        } catch (AuthenticationException) {
            return false;
        }

        return $user instanceof User && mb_strtolower($user->getEmail()) === mb_strtolower(trim($email));
    }
}
