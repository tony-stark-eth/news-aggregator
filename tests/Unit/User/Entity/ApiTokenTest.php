<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Entity;

use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\ValueObject\IssuedApiToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiToken::class)]
#[CoversClass(IssuedApiToken::class)]
final class ApiTokenTest extends TestCase
{
    private User $user;

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->user = new User('token@example.com', 'x');
        $this->now = new \DateTimeImmutable('2026-12-03 09:00:00');
    }

    public function testAnIssuedTokenKeepsOnlyItsHash(): void
    {
        $issued = ApiToken::issue($this->user, '  Glance  ', $this->now);
        $apiToken = $issued->apiToken;

        self::assertMatchesRegularExpression('/^na_[0-9a-f]{40}$/', $issued->token);
        self::assertSame(hash('sha256', $issued->token), $apiToken->getTokenHash());
        self::assertSame(ApiToken::hash($issued->token), $apiToken->getTokenHash());
        self::assertSame(substr($issued->token, 0, 10), $apiToken->getHint());
        self::assertSame('Glance', $apiToken->getName());
        self::assertSame($this->user, $apiToken->getUser());
        self::assertSame($this->now, $apiToken->getCreatedAt());
        self::assertNull($apiToken->getLastUsedAt());
        self::assertNull($apiToken->getId());
        self::assertNotSame($issued->token, ApiToken::issue($this->user, 'Glance', $this->now)->token);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'empty' => ['   '];
        yield 'too long' => [str_repeat('ä', 61)];
    }

    #[DataProvider('badNames')]
    public function testABadNameIsRefused(string $name): void
    {
        try {
            ApiToken::issue($this->user, $name, $this->now);
            self::fail('The name was accepted.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('A token needs a name of 1 to 60 characters.', $e->getMessage());
        }
    }

    public function testTheLongestNameIsAccepted(): void
    {
        self::assertSame(str_repeat('ä', 60), ApiToken::issue($this->user, str_repeat('ä', 60), $this->now)->apiToken->getName());
    }

    public function testAUseIsRecordedAtMostEveryFiveMinutes(): void
    {
        $apiToken = ApiToken::issue($this->user, 'Glance', $this->now)->apiToken;

        self::assertTrue($apiToken->recordUse($this->now));
        self::assertSame($this->now, $apiToken->getLastUsedAt());
        self::assertFalse($apiToken->recordUse($this->now->modify('+299 seconds')));
        self::assertSame($this->now, $apiToken->getLastUsedAt());

        $later = $this->now->modify('+300 seconds');
        self::assertTrue($apiToken->recordUse($later));
        self::assertSame($later, $apiToken->getLastUsedAt());
    }

    public function testATokenForReaderAppsKeepsTheFeverKeyOfEmailAndToken(): void
    {
        $user = new User('Reader.App@Example.com', 'x');

        $issued = ApiToken::issueForReaderApps($user, 'Reader app', $this->now);

        self::assertMatchesRegularExpression('/^na_[0-9a-f]{40}$/', $issued->token);
        self::assertSame(md5('Reader.App@Example.com:' . $issued->token), $issued->apiToken->getFeverKey(), 'the email as shown, not lower-cased');
        self::assertSame(ApiToken::hash($issued->token), $issued->apiToken->getTokenHash());
        self::assertSame('Reader app', $issued->apiToken->getName());
        self::assertSame($user, $issued->apiToken->getUser());
        self::assertSame($this->now, $issued->apiToken->getCreatedAt());
    }

    public function testAnOrdinaryTokenHasNoFeverKey(): void
    {
        self::assertNull(ApiToken::issue($this->user, 'Glance', $this->now)->apiToken->getFeverKey());
        self::assertSame(md5('reader@example.com:na_secret'), ApiToken::feverKey('reader@example.com', 'na_secret'));
    }
}
