<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\ClientLogin;
use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use App\User\Security\ApiTokenHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ClientLogin::class)]
final class ClientLoginTest extends TestCase
{
    private ApiTokenRepositoryInterface&MockObject $tokens;

    private ClientLogin $clientLogin;

    private string $token;

    protected function setUp(): void
    {
        $this->tokens = $this->createMock(ApiTokenRepositoryInterface::class);
        $issued = ApiToken::issueForReaderApps(new User('JÜRGEN@Example.com', 'x'), 'Reader app', new \DateTimeImmutable('2026-12-01'));
        $this->token = $issued->token;
        $this->tokens->method('findOneByToken')->willReturnCallback(
            fn (string $token): ?ApiToken => $token === $this->token ? $issued->apiToken : null,
        );
        $this->clientLogin = new ClientLogin(new ApiTokenHandler($this->tokens, new MockClock(new \DateTimeImmutable('2026-12-03 12:00:00'))));
    }

    public function testTheTokenSignsInItsUserAndItsUseIsRecorded(): void
    {
        $this->tokens->expects(self::once())->method('save')->with(self::callback(
            static fn (ApiToken $apiToken): bool => $apiToken->getLastUsedAt()?->format('Y-m-d H:i') === '2026-12-03 12:00',
        ), true);

        self::assertTrue($this->clientLogin->check('JÜRGEN@Example.com', $this->token));
    }

    public function testTheEmailIsComparedWithoutCaseAndSpaces(): void
    {
        $this->tokens->expects(self::once())->method('save');

        self::assertTrue($this->clientLogin->check(' jürgen@EXAMPLE.com ', $this->token), 'ü is the lower case of Ü');
    }

    public function testAnotherEmailOrAWrongTokenIsRefused(): void
    {
        $this->tokens->expects(self::once())->method('save')->with(self::anything(), true);

        self::assertFalse($this->clientLogin->check('someone@example.com', $this->token));
        self::assertFalse($this->clientLogin->check('jurgen@example.com', $this->token));
        self::assertFalse($this->clientLogin->check('JÜRGEN@Example.com', 'na_' . str_repeat('0', 40)));
        self::assertFalse($this->clientLogin->check('JÜRGEN@Example.com', ''));
    }
}
