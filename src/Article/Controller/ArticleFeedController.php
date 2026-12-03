<?php

declare(strict_types=1);

namespace App\Article\Controller;

use App\Article\Entity\Article;
use App\Article\Feed\AtomFeedBuilder;
use App\Article\Feed\JsonFeedBuilder;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\User\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Feeds of the token user's articles (firewall `feeds`, docs/todo/package-11-outgoing-feeds.md) as JSON Feed 1.1
 * or Atom 1.0: the dashboard's order with mute rules applied, either all articles (optionally one category) or
 * the bookmarks.
 */
final readonly class ArticleFeedController
{
    public const int DEFAULT_LIMIT = 30;

    public const int MAX_LIMIT = 100;

    private const string TITLE = 'News Aggregator';

    public function __construct(
        private ControllerHelper $controller,
        private ArticleRepositoryInterface $articleRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private JsonFeedBuilder $jsonBuilder,
        private AtomFeedBuilder $atomBuilder,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/feeds/articles.{format}', name: 'app_feed_articles', requirements: [
        'format' => 'json|atom',
    ], methods: ['GET'])]
    public function articles(Request $request, string $format): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return $this->error($format, 'An API token is required.', Response::HTTP_UNAUTHORIZED);
        }

        $slug = $request->query->getString('category');
        $category = $slug === '' ? null : $this->categoryRepository->findBySlug($slug);
        if ($slug !== '' && ! $category instanceof Category) {
            return $this->error($format, \sprintf('Unknown category "%s".', $slug), Response::HTTP_NOT_FOUND);
        }

        $articles = $this->articleRepository->findPaginated($category?->getSlug(), null, 1, $this->limit($request), mutedFor: $user);
        $query = $category instanceof Category ? [
            'category' => $category->getSlug(),
        ] : [];

        return $this->feed(
            $format,
            $articles,
            $category instanceof Category ? self::TITLE . ': ' . $category->getName() : self::TITLE,
            $this->urlGenerator->generate('app_dashboard', $query, UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urlGenerator->generate('app_feed_articles', [
                'format' => $format,
                ...$query,
            ], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }

    #[Route('/feeds/bookmarks.{format}', name: 'app_feed_bookmarks', requirements: [
        'format' => 'json|atom',
    ], methods: ['GET'])]
    public function bookmarks(Request $request, string $format): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return $this->error($format, 'An API token is required.', Response::HTTP_UNAUTHORIZED);
        }

        $articles = $this->articleRepository->findPaginated(null, null, 1, $this->limit($request), bookmarkedForUser: $user, mutedFor: $user);

        return $this->feed(
            $format,
            $articles,
            self::TITLE . ': Bookmarks',
            $this->urlGenerator->generate('app_dashboard', [
                'bookmarkedOnly' => 1,
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urlGenerator->generate('app_feed_bookmarks', [
                'format' => $format,
            ], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }

    private function limit(Request $request): int
    {
        return max(1, min(self::MAX_LIMIT, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
    }

    /**
     * @param list<Article> $articles
     */
    private function feed(string $format, array $articles, string $title, string $homePageUrl, string $feedUrl): Response
    {
        if ($format === 'atom') {
            return new Response($this->atomBuilder->build($articles, $title, $homePageUrl, $feedUrl, $this->clock->now()), Response::HTTP_OK, [
                'Content-Type' => 'application/atom+xml; charset=UTF-8',
            ]);
        }

        $response = new JsonResponse($this->jsonBuilder->build($articles, $title, $homePageUrl, $feedUrl));
        $response->headers->set('Content-Type', 'application/feed+json');

        return $response;
    }

    private function error(string $format, string $message, int $status): Response
    {
        if ($format === 'atom') {
            return new Response($message, $status, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        return new JsonResponse([
            'error' => $message,
        ], $status);
    }
}
