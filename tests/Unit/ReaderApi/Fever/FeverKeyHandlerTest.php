<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Fever;

use App\ReaderApi\Fever\FeverKeyHandler;
use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

#[CoversClass(FeverKeyHandler::class)]
final class FeverKeyHandlerTest extends TestCase
{
    private ApiTokenRepositoryInterface&MockObject $tokens;

    private MockClock $clock;

    private FeverKeyHandler $handler;

    protected function setUp(): void
    {
        $this->tokens = $this->createMock(ApiTokenRepositoryInterface::class);
        $this->clock = new MockClock(new \DateTimeImmutable('2026-12-03 09:00:00'));
        $this->handler = new FeverKeyHandler($this->tokens, $this->clock);
    }

    public function testAKnownKeySignsInItsUserAndRecordsTheUseOnce(): void
    {
        $user = new User('reader@example.com', 'x');
        $issued = ApiToken::issueForReaderApps($user, 'Reader app', $this->clock->now());
        $key = (string) $issued->apiToken->getFeverKey();
        $this->tokens->method('findOneByFeverKey')->willReturnCallback(
            static fn (string $feverKey): ?ApiToken => $feverKey === $key ? $issued->apiToken : null,
        );
        $saves = 0;
        $this->tokens->expects(self::once())->method('save')->with($issued->apiToken, true)->willReturnCallback(static function () use (&$saves): void {
            ++$saves;
        });

        $badge = $this->handler->getUserBadgeFrom($key);
        self::assertSame(1, $saves, 'the first use is written');
        $this->handler->getUserBadgeFrom($key);

        self::assertSame('reader@example.com', $badge->getUserIdentifier());
        self::assertSame($user, $badge->getUser());
        self::assertEquals($this->clock->now(), $issued->apiToken->getLastUsedAt());
    }

    public function testAnUnknownKeyIsRefused(): void
    {
        $this->tokens->method('findOneByFeverKey')->willReturn(null);
        $this->tokens->expects(self::never())->method('save');

        try {
            $this->handler->getUserBadgeFrom(str_repeat('0', 32));
            self::fail('The key was accepted.');
        } catch (BadCredentialsException $e) {
            self::assertSame('Invalid Fever API key.', $e->getMessage());
        }
    }
}
