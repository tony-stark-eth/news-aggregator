<?php

declare(strict_types=1);

namespace App\Source\Controller;

use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Service\SourceFetchDispatcherInterface;
use App\User\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class FetchAllSourcesController
{
    public function __construct(
        private ControllerHelper $controller,
        private SourceRepositoryInterface $sourceRepository,
        private SourceFetchDispatcherInterface $fetchDispatcher,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/sources/fetch-all', name: 'app_sources_fetch_all', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $isHtmx = $request->headers->has('HX-Request');

        $token = $request->headers->get('X-CSRF-Token')
            ?? $request->request->getString('_token');
        if (! $this->controller->isCsrfTokenValid('fetch_all_sources', $token)) {
            if ($isHtmx) {
                return new Response('Invalid CSRF token.', Response::HTTP_FORBIDDEN);
            }

            $this->controller->addFlash('error', 'Invalid CSRF token.');

            return new RedirectResponse($this->urlGenerator->generate('app_sources'));
        }

        $count = $this->fetchDispatcher->dispatch($this->sourceRepository->findEnabled());

        if ($isHtmx) {
            return new Response(
                '<span class="badge badge-success badge-sm">Queued ' . $count . ' sources</span>',
                Response::HTTP_OK,
            );
        }

        $this->controller->addFlash('success', 'Fetch triggered for ' . $count . ' sources.');

        return new RedirectResponse($this->urlGenerator->generate('app_sources'));
    }
}
