<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Security;

use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use App\User\Security\ApiTokenHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

#[CoversClass(ApiTokenHandler::class)]
final class ApiTokenHandlerTest extends TestCase
{
    private ApiTokenRepositoryInterface&MockObject $tokens;

    private MockClock $clock;

    private ApiTokenHandler $handler;

    private int $saves = 0;

    protected function setUp(): void
    {
        $this->tokens = $this->createMock(ApiTokenRepositoryInterface::class);
        $this->clock = new MockClock(new \DateTimeImmutable('2026-12-03 09:00:00'));
        $this->handler = new ApiTokenHandler($this->tokens, $this->clock);
    }

    public function testAKnownTokenSignsInItsUserAndRecordsTheUse(): void
    {
        $user = new User('token@example.com', 'x');
        $issued = ApiToken::issue($user, 'Glance', $this->clock->now());
        $this->tokens->method('findOneByToken')->willReturnCallback(
            static fn (string $token): ?ApiToken => $token === $issued->token ? $issued->apiToken : null,
        );
        $this->tokens->expects(self::once())->method('save')->with($issued->apiToken, true)
            ->willReturnCallback(function (): void {
                ++$this->saves;
            });

        $badge = $this->handler->getUserBadgeFrom($issued->token);
        self::assertSame(1, $this->saves, 'the first use is written');
        // A second request within five minutes does not write again
        $this->handler->getUserBadgeFrom($issued->token);

        self::assertSame('token@example.com', $badge->getUserIdentifier());
        self::assertSame($user, $badge->getUser());
        self::assertEquals($this->clock->now(), $issued->apiToken->getLastUsedAt());
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $this->tokens->method('findOneByToken')->willReturn(null);
        $this->tokens->expects(self::never())->method('save');

        $this->expectException(BadCredentialsException::class);

        $this->handler->getUserBadgeFrom('na_' . str_repeat('0', 40));
    }

    public function testAStringWithoutThePrefixIsNotLookedUp(): void
    {
        $this->tokens->expects(self::never())->method('findOneByToken');

        $this->expectException(BadCredentialsException::class);

        $this->handler->getUserBadgeFrom('eyJhbGciOiJIUzI1NiJ9.e30.x');
    }
}
