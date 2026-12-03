<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Fever;

use App\ReaderApi\Fever\FeverUnauthorized;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

#[CoversClass(FeverUnauthorized::class)]
final class FeverUnauthorizedTest extends TestCase
{
    public function testAWrongKeyGetsAuthZeroWithStatus200(): void
    {
        $this->assertAuthZero(new FeverUnauthorized()->onAuthenticationFailure(new Request(), new BadCredentialsException()));
    }

    public function testTheEntryPointAnswersTheSame(): void
    {
        $this->assertAuthZero(new FeverUnauthorized()->start(new Request()));
    }

    private function assertAuthZero(Response $response): void
    {
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('{"api_version":3,"auth":0}', $response->getContent());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
    }
}
