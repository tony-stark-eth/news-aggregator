<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleLoginExtractor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(GoogleLoginExtractor::class)]
final class GoogleLoginExtractorTest extends TestCase
{
    public function testItReadsGoogleLoginAndBearer(): void
    {
        foreach ([
            'GoogleLogin auth=na_abc' => 'na_abc',
            'googlelogin  auth=na_abc ' => 'na_abc',
            ' GoogleLogin auth=na_abc' => 'na_abc',
            'Bearer na_def' => 'na_def',
            'bearer   na_def' => 'na_def',
        ] as $header => $token) {
            self::assertSame($token, $this->extract($header), $header);
        }
    }

    public function testAnythingElseIsNoToken(): void
    {
        foreach ([null, '', 'GoogleLogin auth=', 'GoogleLogin na_abc', 'Basic bWU6cHc=', 'GoogleLogin auth=na_a b', 'Bearer', 'xGoogleLogin auth=na_abc', "Bearer na_def\nx", 'Bearer na_def x'] as $header) {
            self::assertNull($this->extract($header), var_export($header, true));
        }
    }

    private function extract(?string $header): ?string
    {
        $request = new Request();
        if ($header !== null) {
            $request->headers->set('Authorization', $header);
        }

        return new GoogleLoginExtractor()->extractAccessToken($request);
    }
}
