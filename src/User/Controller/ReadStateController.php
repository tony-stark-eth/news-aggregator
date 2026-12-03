<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\User\Entity\User;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleReadRepositoryInterface;
use App\User\Service\StoryReadMarkerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Marks an article read. With `story=1` (assets/ts/mark-as-read.ts sends it when an article of a story is opened,
 * not when a card is merely scrolled past) every member of the story the user can see is marked too.
 */
final readonly class ReadStateController
{
    public function __construct(
        private ControllerHelper $controller,
        private ArticleRepositoryInterface $articleRepository,
        private UserArticleReadRepositoryInterface $userArticleReadRepository,
        private ClockInterface $clock,
        private StoryReadMarkerInterface $storyReadMarker,
    ) {
    }

    #[Route('/articles/{id}/read', name: 'app_article_read', methods: ['POST'])]
    public function __invoke(Request $request, int $id): JsonResponse
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new JsonResponse([
                'error' => 'unauthorized',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $article = $this->articleRepository->findById($id);
        if (! $article instanceof Article) {
            return new JsonResponse([
                'error' => 'not found',
            ], Response::HTTP_NOT_FOUND);
        }

        // Check if already read
        $existing = $this->userArticleReadRepository->findByUserAndArticle($user, $article);

        if (! $existing instanceof UserArticleRead) {
            $read = new UserArticleRead($user, $article, $this->clock->now());
            $this->userArticleReadRepository->save($read, flush: true);
        }

        $clusterId = $article->getCluster()?->getId();
        if ($clusterId !== null && $request->query->getBoolean('story')) {
            $this->storyReadMarker->markRead($user, $clusterId);
        }

        return new JsonResponse([
            'status' => 'ok',
        ]);
    }
}
