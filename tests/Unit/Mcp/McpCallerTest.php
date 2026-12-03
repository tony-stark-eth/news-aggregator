<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp;

use App\Mcp\McpCaller;
use App\User\Entity\User;
use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(McpCaller::class)]
final class McpCallerTest extends TestCase
{
    public function testTheUserOfTheTokenIsReturned(): void
    {
        $user = new User('mcp@example.com', 'hashed');
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        self::assertSame($user, new McpCaller($security)->user());
    }

    public function testWithoutAUserThereIsAToolError(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('An API token is required.');

        new McpCaller($security)->user();
    }

    public function testAForeignUserTypeIsNotAnAppUser(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('x', null));

        $this->expectException(ToolCallException::class);

        new McpCaller($security)->user();
    }
}
