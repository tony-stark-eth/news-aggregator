<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Mercure;

use App\Shared\Mercure\OptionalHub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\Jwt\TokenFactoryInterface;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

#[CoversClass(OptionalHub::class)]
final class OptionalHubTest extends TestCase
{
    /**
     * @var list<Update>
     */
    private array $published = [];

    public function testPublishesThroughTheHubWhenAnUrlIsSet(): void
    {
        $hub = new OptionalHub($this->inner(), 'http://php/.well-known/mercure');

        self::assertSame('urn:uuid:1', $hub->publish(new Update('/articles', '{}')));
        self::assertCount(1, $this->published);
    }

    public function testDropsUpdatesWithoutAnUrl(): void
    {
        $hub = new OptionalHub($this->inner(), ' ');

        self::assertSame('', $hub->publish(new Update('/articles', '{}')));
        self::assertSame([], $this->published);
    }

    public function testDelegatesEverythingElse(): void
    {
        $inner = $this->inner();
        $hub = new OptionalHub($inner, '');

        self::assertSame('/.well-known/mercure', $hub->getPublicUrl());
        self::assertInstanceOf(TokenFactoryInterface::class, $hub->getFactory());
        self::assertSame($inner->getFactory(), $hub->getFactory());
        self::assertSame(ProtocolVersion::V1, $hub->getProtocolVersion());
        self::assertSame('standalone_cookie', $hub->getCookieName());
    }

    private function inner(): MockHub
    {
        return new MockHub(
            '/.well-known/mercure',
            new StaticTokenProvider('token'),
            function (Update $update): string {
                $this->published[] = $update;

                return 'urn:uuid:1';
            },
            $this->createStub(TokenFactoryInterface::class),
            null,
            'standalone_cookie',
        );
    }
}
