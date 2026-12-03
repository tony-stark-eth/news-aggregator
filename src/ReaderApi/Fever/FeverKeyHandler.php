<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Signs in the owner of the API token whose Fever key a reader app sent (firewall `fever`) and records the use, like
 * ApiTokenHandler does for bearer tokens.
 */
final readonly class FeverKeyHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private ApiTokenRepositoryInterface $apiTokenRepository,
        private ClockInterface $clock,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $apiToken = $this->apiTokenRepository->findOneByFeverKey($accessToken);
        if (! $apiToken instanceof ApiToken) {
            throw new BadCredentialsException('Invalid Fever API key.');
        }

        if ($apiToken->recordUse($this->clock->now())) {
            $this->apiTokenRepository->save($apiToken, flush: true);
        }

        $user = $apiToken->getUser();

        return new UserBadge($user->getUserIdentifier(), static fn (): User => $user);
    }
}
