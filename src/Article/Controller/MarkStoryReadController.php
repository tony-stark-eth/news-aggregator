<?php

declare(strict_types=1);

namespace App\Article\Controller;

use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\User\Entity\User;
use App\User\Service\StoryReadMarkerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * "Mark story read" on the story page: marks every member the user can see. assets/ts/story-page.ts posts it and
 * swaps in the story again; a plain form post goes back to the story page.
 */
final readonly class MarkStoryReadController
{
    public function __construct(
        private ControllerHelper $controller,
        private StoryClusterRepositoryInterface $storyRepository,
        private StoryReadMarkerInterface $storyReadMarker,
        private StoryResponder $responder,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/stories/{id}/read', name: 'app_story_read', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    public function __invoke(Request $request, int $id): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        if (! $this->controller->isCsrfTokenValid('mark_story_read', $request->request->getString('_token'))) {
            return new Response('Invalid CSRF token.', Response::HTTP_FORBIDDEN);
        }

        $story = $this->storyRepository->findById($id);
        if (! $story instanceof StoryCluster) {
            throw new NotFoundHttpException('Story not found.');
        }

        $this->storyReadMarker->markRead($user, $id);
        if ($request->isXmlHttpRequest()) {
            return $this->responder->respond($request, $story, $user);
        }

        return new RedirectResponse($this->urlGenerator->generate('app_story', [
            'id' => $id,
        ]));
    }
}
