<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * "Reader apps" on /api-tokens (docs/todo/package-14-reader-apps.md): issues a token for reader apps (with its Fever
 * key) and answers htmx with the Fever and Google Reader server URLs, user name and password, shown once like
 * "Connect an assistant".
 */
final readonly class ConnectReaderAppController
{
    public const string TOKEN_NAME = 'Reader app';

    public const string GOOGLE_READER_PATH = '/greader';

    public function __construct(
        private ControllerHelper $controller,
        private ApiTokenRepositoryInterface $apiTokenRepository,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/api-tokens/connect-reader-app', name: 'app_api_tokens_connect_reader_app', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $token = $request->headers->get('X-CSRF-Token') ?? $request->request->getString('_token');
        if (! $this->controller->isCsrfTokenValid('connect_reader_app', $token)) {
            return new Response('Invalid CSRF token.', Response::HTTP_FORBIDDEN);
        }

        $issued = ApiToken::issueForReaderApps($user, self::TOKEN_NAME, $this->clock->now());
        $this->apiTokenRepository->save($issued->apiToken, flush: true);

        $response = $this->controller->render('api_token/_connect_reader_app.html.twig', [
            'name' => $issued->apiToken->getName(),
            'url' => $this->urlGenerator->generate('app_fever', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'googleReaderUrl' => $request->getUriForPath(self::GOOGLE_READER_PATH),
            'userName' => $user->getEmail(),
            'password' => $issued->token,
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
