<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleReaderFeeds;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class SubscriptionListController
{
    public function __construct(
        private GoogleReaderFeeds $feeds,
    ) {
    }

    #[Route('/greader/reader/api/0/subscription/list', name: 'app_greader_subscription_list', methods: ['GET', 'POST'])]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->feeds->subscriptions());
    }
}
