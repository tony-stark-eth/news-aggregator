<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use App\User\Entity\ApiToken;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The action token of `/greader/reader/api/0/token` (the `T` field of write calls): 57 hex characters derived from the
 * API token's hash and the app secret, so it stays the same for one API token and dies with it.
 */
final readonly class ActionToken
{
    public const int LENGTH = 57;

    public function __construct(
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    public function for(#[\SensitiveParameter] string $accessToken): string
    {
        return substr(hash_hmac('sha256', 'greader-action:' . ApiToken::hash($accessToken), $this->secret), 0, self::LENGTH);
    }
}
