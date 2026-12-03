<?php

declare(strict_types=1);

namespace App\User\Security;

use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Signs in the owner of an API token on the `feeds` firewall (header `Authorization: Bearer` or `?access_token=`).
 */
final readonly class ApiTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private ApiTokenRepositoryInterface $apiTokenRepository,
        private ClockInterface $clock,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $apiToken = str_starts_with($accessToken, ApiToken::PREFIX)
            ? $this->apiTokenRepository->findOneByToken($accessToken)
            : null;
        if (! $apiToken instanceof ApiToken) {
            throw new BadCredentialsException('Invalid API token.');
        }

        if ($apiToken->recordUse($this->clock->now())) {
            $this->apiTokenRepository->save($apiToken, flush: true);
        }

        $user = $apiToken->getUser();

        return new UserBadge($user->getUserIdentifier(), static fn (): User => $user);
    }
}
