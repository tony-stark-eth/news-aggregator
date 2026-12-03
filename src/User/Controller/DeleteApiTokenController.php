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

final readonly class DeleteApiTokenController
{
    public function __construct(
        private ControllerHelper $controller,
        private ApiTokenRepositoryInterface $apiTokenRepository,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/api-tokens/{id}/delete', name: 'app_api_tokens_delete', methods: ['POST'])]
    public function __invoke(Request $request, int $id): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $isHtmx = $request->headers->has('HX-Request');
        $token = $request->headers->get('X-CSRF-Token') ?? $request->request->getString('_token');
        if (! $this->controller->isCsrfTokenValid('delete_api_token', $token)) {
            return $this->answer($isHtmx, 'error', 'Invalid CSRF token.', Response::HTTP_FORBIDDEN);
        }

        $apiToken = $this->apiTokenRepository->findOneByIdAndUser($id, $user);
        if (! $apiToken instanceof ApiToken) {
            return $this->answer($isHtmx, 'error', 'API token not found.', Response::HTTP_NOT_FOUND);
        }

        $this->apiTokenRepository->remove($apiToken, flush: true);

        return $this->answer($isHtmx, 'success', \sprintf('Revoked token "%s".', $apiToken->getName()), Response::HTTP_OK);
    }

    private function answer(bool $isHtmx, string $type, string $message, int $status): Response
    {
        if ($isHtmx) {
            return new Response($status === Response::HTTP_OK ? '' : $message, $status);
        }

        $this->controller->addFlash($type, $message);

        return new RedirectResponse($this->urlGenerator->generate('app_api_tokens'));
    }
}
