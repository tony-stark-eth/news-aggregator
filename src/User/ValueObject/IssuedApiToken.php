<?php

declare(strict_types=1);

namespace App\User\ValueObject;

use App\User\Entity\ApiToken;

/**
 * A freshly issued token: the entity to store and the token itself, which is shown once and never stored.
 */
final readonly class IssuedApiToken
{
    public function __construct(
        public ApiToken $apiToken,
        #[\SensitiveParameter]
        public string $token,
    ) {
    }
}
