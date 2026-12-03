<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The API tokens of the signed-in user, the form to issue one and, once, the token just issued.
 */
final readonly class ApiTokensController
{
    /**
     * Session key under which CreateApiTokenController leaves a new token for exactly one page view.
     */
    public const string ISSUED_SESSION_KEY = 'api_token.issued';

    public function __construct(
        private ControllerHelper $controller,
        private ApiTokenRepositoryInterface $apiTokenRepository,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/api-tokens', name: 'app_api_tokens', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $issued = $request->hasSession() ? $request->getSession()->remove(self::ISSUED_SESSION_KEY) : null;

        $response = $this->controller->render('api_token/index.html.twig', [
            'tokens' => $this->apiTokenRepository->findByUser($user),
            'issued' => \is_array($issued) ? $issued : null,
            'nameMaxLength' => ApiToken::NAME_MAX_LENGTH,
        ]);
        // The page may show a token once; never keep a copy of it
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
