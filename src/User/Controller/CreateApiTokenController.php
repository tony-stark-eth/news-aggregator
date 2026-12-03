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
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class CreateApiTokenController
{
    public function __construct(
        private ControllerHelper $controller,
        private ApiTokenRepositoryInterface $apiTokenRepository,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/api-tokens', name: 'app_api_tokens_create', methods: ['POST'])]
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $back = new RedirectResponse($this->urlGenerator->generate('app_api_tokens'));
        if (! $this->controller->isCsrfTokenValid('create_api_token', $request->request->getString('_token'))) {
            $this->controller->addFlash('error', 'Invalid CSRF token.');

            return $back;
        }

        try {
            $issued = ApiToken::issue($user, $request->request->getString('name'), $this->clock->now());
        } catch (\InvalidArgumentException $e) {
            $this->controller->addFlash('error', $e->getMessage());

            return $back;
        }

        $this->apiTokenRepository->save($issued->apiToken, flush: true);
        // Shown once by ApiTokensController, not as a flash: flashes end up in the toast region of every page
        $request->getSession()->set(ApiTokensController::ISSUED_SESSION_KEY, [
            'name' => $issued->apiToken->getName(),
            'token' => $issued->token,
        ]);

        return $back;
    }
}
