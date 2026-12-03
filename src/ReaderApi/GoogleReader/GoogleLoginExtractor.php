<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\AccessToken\AccessTokenExtractorInterface;

/**
 * Reads the API token from `Authorization: GoogleLogin auth=<token>` (what ClientLogin hands out) or
 * `Authorization: Bearer <token>`.
 */
final readonly class GoogleLoginExtractor implements AccessTokenExtractorInterface
{
    public function extractAccessToken(Request $request): ?string
    {
        $header = $request->headers->get('Authorization') ?? '';
        if (preg_match('/^(?:GoogleLogin\s+auth=|Bearer\s+)(\S+)$/iD', trim($header), $match) !== 1) {
            return null;
        }

        return $match[1];
    }
}
