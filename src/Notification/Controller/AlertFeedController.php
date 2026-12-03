<?php

declare(strict_types=1);

namespace App\Notification\Controller;

use App\Article\Controller\ArticleFeedController;
use App\Notification\Feed\AlertAtomFeedBuilder;
use App\Notification\Repository\NotificationLogRepositoryInterface;
use App\User\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Atom feed of the token user's alert matches (firewall `feeds`, docs/todo/package-11-outgoing-feeds.md step 4).
 * Mute rules do not apply, like everywhere else in alerts.
 */
final readonly class AlertFeedController
{
    public function __construct(
        private ControllerHelper $controller,
        private NotificationLogRepositoryInterface $notificationLogRepository,
        private AlertAtomFeedBuilder $builder,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/feeds/alerts.atom', name: 'app_feed_alerts', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new Response('An API token is required.', Response::HTTP_UNAUTHORIZED, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        $limit = max(1, min(ArticleFeedController::MAX_LIMIT, $request->query->getInt('limit', ArticleFeedController::DEFAULT_LIMIT)));

        return new Response($this->builder->build(
            $this->notificationLogRepository->findRecentForUser($user, $limit),
            'News Aggregator: Alert matches',
            $this->urlGenerator->generate('app_alerts', [], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urlGenerator->generate('app_feed_alerts', [], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->clock->now(),
        ), Response::HTTP_OK, [
            'Content-Type' => 'application/atom+xml; charset=UTF-8',
        ]);
    }
}
