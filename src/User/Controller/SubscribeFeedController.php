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
 * "Subscribe" in the dashboard toolbar (docs/todo/package-11-outgoing-feeds.md, step 3): issues a token named after
 * the current view (all articles, one category or the bookmarks) and answers htmx with the Atom and JSON URLs of
 * that view, shown once. Tokens are stored as hashes, so an existing one cannot fill in a URL.
 */
final readonly class SubscribeFeedController
{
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

        $bookmarks = $request->request->getString('feed') === 'bookmarks';
        $slug = $bookmarks ? '' : $request->request->getString('category');
        $category = $slug === '' ? null : $this->categoryRepository->findBySlug($slug);
        if ($slug !== '' && ! $category instanceof Category) {
            return new Response(\sprintf('Unknown category "%s".', $slug), Response::HTTP_NOT_FOUND);
        }

        $view = match (true) {
            $bookmarks => 'Bookmarks',
            $category instanceof Category => $category->getName(),
            default => 'All articles',
        };
        $issued = ApiToken::issue($user, 'Feed: ' . $view, $this->clock->now());
        $this->apiTokenRepository->save($issued->apiToken, flush: true);

        $query = [
            'access_token' => $issued->token,
        ];
        if ($category instanceof Category) {
            $query = [
                'category' => $category->getSlug(),
                ...$query,
            ];
        }

        $response = $this->controller->render('api_token/_subscribe.html.twig', [
            'view' => $view,
            'name' => $issued->apiToken->getName(),
            'atomUrl' => $this->feedUrl($bookmarks, 'atom', $query),
            'jsonUrl' => $this->feedUrl($bookmarks, 'json', $query),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * @param array<string, string> $query
     */
    private function feedUrl(bool $bookmarks, string $format, array $query): string
    {
        return $this->urlGenerator->generate($bookmarks ? 'app_feed_bookmarks' : 'app_feed_articles', [
            'format' => $format,
            ...$query,
        ], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
