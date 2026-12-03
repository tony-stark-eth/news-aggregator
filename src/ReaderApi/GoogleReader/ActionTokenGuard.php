<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Write calls must carry the action token of `/token` as `T`. Without it, or with a wrong one, the answer is a 401
 * with `X-Reader-Google-Bad-Token: true`, on which clients fetch a new token and try again. The token is trimmed:
 * Read You sends the body of `/token` as it came, with its line break.
 */
final readonly class ActionTokenGuard
{
    public const string BAD_TOKEN_HEADER = 'X-Reader-Google-Bad-Token';

    public function __construct(
        private GoogleLoginExtractor $extractor,
        private ActionToken $actionToken,
    ) {
    }

    /**
     * @return Response|null the 401 to send, or null when the action token is right
     */
    public function reject(Request $request, RawParameters $parameters): ?Response
    {
        $accessToken = $this->extractor->extractAccessToken($request);
        $candidate = $parameters->first('T');
        if ($accessToken !== null && $candidate !== null && hash_equals($this->actionToken->for($accessToken), trim($candidate))) {
            return null;
        }

        return new Response('Unauthorized', Response::HTTP_UNAUTHORIZED, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            self::BAD_TOKEN_HEADER => 'true',
        ]);
    }
}
