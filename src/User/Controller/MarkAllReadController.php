<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\User\Entity\User;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class MarkAllReadController
{
    public function __construct(
        private ControllerHelper $controller,
        private UserArticleReadRepositoryInterface $userArticleReadRepository,
        private ClockInterface $clock,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/articles/read-all', name: 'app_articles_read_all', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $token = $request->headers->get('X-CSRF-Token')
            ?? $request->request->getString('_token');
        if (! $this->controller->isCsrfTokenValid('mark_all_read', $token)) {
            if ($request->headers->has('HX-Request')) {
                return new Response('Invalid CSRF token.', Response::HTTP_FORBIDDEN);
            }

            return new RedirectResponse($this->urlGenerator->generate('app_dashboard'));
        }

        $this->userArticleReadRepository->markAllReadForUser($user, $this->clock->now());

        // The unread counts in the header and on the category chips change too, and the feed keeps its filters:
        // a reload of the page is simpler and less error-prone than swapping each of them out of band (#285)
        if ($request->headers->has('HX-Request')) {
            return new Response('', Response::HTTP_OK, [
                'HX-Refresh' => 'true',
            ]);
        }

        return new RedirectResponse($this->urlGenerator->generate('app_dashboard'));
    }
}
