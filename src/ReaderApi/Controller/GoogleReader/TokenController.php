<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use App\ReaderApi\GoogleReader\ActionToken;
use App\ReaderApi\GoogleReader\GoogleLoginExtractor;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class TokenController
{
    public function __construct(
        private GoogleLoginExtractor $extractor,
        private ActionToken $actionToken,
    ) {
    }

    #[Route('/greader/reader/api/0/token', name: 'app_greader_token', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        $accessToken = $this->extractor->extractAccessToken($request) ?? throw new AccessDeniedException();

        return new Response($this->actionToken->for($accessToken) . "\n", Response::HTTP_OK, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
