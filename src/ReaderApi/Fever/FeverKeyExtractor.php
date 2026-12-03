<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\AccessToken\AccessTokenExtractorInterface;

/**
 * Reads the Fever `api_key` (md5 of "<user name>:<password>") from the POST body of a request on the `fever`
 * firewall. Anything but 32 hex characters is no key at all, so the request ends at the entry point (auth 0).
 */
final readonly class FeverKeyExtractor implements AccessTokenExtractorInterface
{
    public function extractAccessToken(Request $request): ?string
    {
        // all(): get() throws on an array (api_key[]=…)
        $key = $request->request->all()['api_key'] ?? null;
        if (! \is_string($key) || preg_match('/^[0-9a-f]{32}$/iD', $key) !== 1) {
            return null;
        }

        return strtolower($key);
    }
}
