<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleReaderUnauthorized;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

#[CoversClass(GoogleReaderUnauthorized::class)]
final class GoogleReaderUnauthorizedTest extends TestCase
{
    public function testAFailureAndAMissingTokenAreAPlainTextUnauthorized(): void
    {
        $unauthorized = new GoogleReaderUnauthorized();

        foreach ([
            $unauthorized->onAuthenticationFailure(new Request(), new BadCredentialsException()),
            $unauthorized->start(new Request()),
        ] as $response) {
            self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
            self::assertSame('Unauthorized', $response->getContent());
            self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
        }
    }
}
