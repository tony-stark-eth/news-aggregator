<?php

declare(strict_types=1);

namespace App\Article\Controller;

use App\Article\Feed\JsonFeedBuilder;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\User\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * JSON Feed 1.1 of the token user's articles (firewall `feeds`, docs/todo/package-11-outgoing-feeds.md): the
 * dashboard's order, mute rules applied, optionally one category.
 */
final readonly class ArticlesJsonFeedController
{
    public const int DEFAULT_LIMIT = 30;

    public const int MAX_LIMIT = 100;

    public function __construct(
        private ControllerHelper $controller,
        private ArticleRepositoryInterface $articleRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private JsonFeedBuilder $builder,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/feeds/articles.json', name: 'app_feed_articles_json', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new JsonResponse([
                'error' => 'An API token is required.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $slug = $request->query->getString('category');
        $category = $slug === '' ? null : $this->categoryRepository->findBySlug($slug);
        if ($slug !== '' && ! $category instanceof Category) {
            return new JsonResponse([
                'error' => \sprintf('Unknown category "%s".', $slug),
            ], Response::HTTP_NOT_FOUND);
        }

        $limit = max(1, min(self::MAX_LIMIT, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
        $articles = $this->articleRepository->findPaginated($category?->getSlug(), null, 1, $limit, mutedFor: $user);
        $query = $category instanceof Category ? [
            'category' => $category->getSlug(),
        ] : [];

        $feed = $this->builder->build(
            $articles,
            $category instanceof Category ? 'News Aggregator: ' . $category->getName() : 'News Aggregator',
            $this->urlGenerator->generate('app_dashboard', $query, UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urlGenerator->generate('app_feed_articles_json', $query, UrlGeneratorInterface::ABSOLUTE_URL),
        );

        $response = new JsonResponse($feed);
        $response->headers->set('Content-Type', 'application/feed+json');

        return $response;
    }
}
