<?php

declare(strict_types=1);

namespace App\Digest\Controller;

use App\Article\Controller\ArticleFeedController;
use App\Digest\Feed\DigestAtomFeedBuilder;
use App\Digest\Repository\DigestLogRepositoryInterface;
use App\User\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Atom feed of the token user's generated digests (firewall `feeds`, docs/todo/package-11-outgoing-feeds.md step 4).
 */
final readonly class DigestFeedController
{
    public function __construct(
        private ControllerHelper $controller,
        private DigestLogRepositoryInterface $digestLogRepository,
        private DigestAtomFeedBuilder $builder,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/feeds/digests.atom', name: 'app_feed_digests', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new Response('An API token is required.', Response::HTTP_UNAUTHORIZED, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        $limit = max(1, min(ArticleFeedController::MAX_LIMIT, $request->query->getInt('limit', ArticleFeedController::DEFAULT_LIMIT)));

        $digests = $this->digestLogRepository->findRecentForUser($user, $limit);
        $urls = [];
        foreach ($digests as $digest) {
            $id = (int) $digest->getId();
            $urls[$id] = $this->urlGenerator->generate('app_digests_log_view', [
                'id' => $id,
            ], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return new Response($this->builder->build(
            $digests,
            'News Aggregator: Digests',
            $this->urlGenerator->generate('app_digests', [], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urlGenerator->generate('app_feed_digests', [], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->clock->now(),
            $urls,
        ), Response::HTTP_OK, [
            'Content-Type' => 'application/atom+xml; charset=UTF-8',
        ]);
    }
}
