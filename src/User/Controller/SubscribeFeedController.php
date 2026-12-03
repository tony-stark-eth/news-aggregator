<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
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
 * "Subscribe" in the dashboard toolbar and on the alert and digest pages (docs/todo/package-11-outgoing-feeds.md,
 * steps 3 and 4): issues a token named after the view (all articles, one category, the bookmarks, alert matches or
 * digests) and answers htmx with the feed URLs of that view, shown once. Tokens are stored as hashes, so an existing
 * one cannot fill in a URL.
 */
final readonly class SubscribeFeedController
{
    /**
     * Feeds without a JSON variant: form value => [route, view name].
     */
    private const array ATOM_ONLY = [
        'alerts' => ['app_feed_alerts', 'Alert matches'],
        'digests' => ['app_feed_digests', 'Digests'],
    ];

    public function __construct(
        private ControllerHelper $controller,
        private ApiTokenRepositoryInterface $apiTokenRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/api-tokens/subscribe', name: 'app_api_tokens_subscribe', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $token = $request->headers->get('X-CSRF-Token') ?? $request->request->getString('_token');
        if (! $this->controller->isCsrfTokenValid('subscribe_feed', $token)) {
            return new Response('Invalid CSRF token.', Response::HTTP_FORBIDDEN);
        }

        $feed = $request->request->getString('feed');
        $atomOnly = self::ATOM_ONLY[$feed] ?? null;
        if ($atomOnly !== null) {
            return $this->issue($user, $atomOnly[1], $atomOnly[0], [], formats: false);
        }

        return $this->subscribeToArticles($user, $feed === 'bookmarks', $request->request->getString('category'));
    }

    /**
     * All articles, one category or the bookmarks: Atom and JSON.
     */
    private function subscribeToArticles(User $user, bool $bookmarks, string $slug): Response
    {
        $slug = $bookmarks ? '' : $slug;
        $category = $slug === '' ? null : $this->categoryRepository->findBySlug($slug);
        if ($slug !== '' && ! $category instanceof Category) {
            return new Response(\sprintf('Unknown category "%s".', $slug), Response::HTTP_NOT_FOUND);
        }

        $view = match (true) {
            $bookmarks => 'Bookmarks',
            $category instanceof Category => $category->getName(),
            default => 'All articles',
        };

        return $this->issue($user, $view, $bookmarks ? 'app_feed_bookmarks' : 'app_feed_articles', $category instanceof Category ? [
            'category' => $category->getSlug(),
        ] : [], formats: true);
    }

    /**
     * Issues the token and renders the feed URLs with it. A route with a `{format}` parameter serves Atom and JSON;
     * the alert and digest feeds are Atom only.
     *
     * @param array<string, string> $query
     */
    private function issue(User $user, string $view, string $route, array $query, bool $formats): Response
    {
        $issued = ApiToken::issue($user, 'Feed: ' . $view, $this->clock->now());
        $this->apiTokenRepository->save($issued->apiToken, flush: true);
        $query = [
            ...$query,
            'access_token' => $issued->token,
        ];

        $response = $this->controller->render('api_token/_subscribe.html.twig', [
            'view' => $view,
            'name' => $issued->apiToken->getName(),
            'atomUrl' => $this->feedUrl($route, $formats ? 'atom' : null, $query),
            'jsonUrl' => $formats ? $this->feedUrl($route, 'json', $query) : null,
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * @param array<string, string> $query
     */
    private function feedUrl(string $route, ?string $format, array $query): string
    {
        return $this->urlGenerator->generate($route, $format === null ? $query : [
            'format' => $format,
            ...$query,
        ], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
