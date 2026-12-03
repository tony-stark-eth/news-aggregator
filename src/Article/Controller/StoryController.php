<?php

declare(strict_types=1);

namespace App\Article\Controller;

use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\User\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The story page (docs/todo/package-15-story-clusters.md, step 3): the members as a timeline with the rule-based
 * coverage comparison. The "N sources" badge of a card links here; from 1280px the dashboard opens it in the reader
 * pane (assets/ts/article-reader.ts).
 */
final readonly class StoryController
{
    public function __construct(
        private ControllerHelper $controller,
        private StoryClusterRepositoryInterface $storyRepository,
        private StoryResponder $responder,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/stories/{id}', name: 'app_story', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    public function __invoke(Request $request, int $id): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $story = $this->storyRepository->findById($id);
        if (! $story instanceof StoryCluster) {
            throw new NotFoundHttpException('Story not found.');
        }

        return $this->responder->respond($request, $story, $user);
    }
}
