<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleReaderUnreadCounts;
use App\User\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class UnreadCountController
{
    public function __construct(
        private GoogleReaderUnreadCounts $unreadCounts,
    ) {
    }

    #[Route('/greader/reader/api/0/unread-count', name: 'app_greader_unread_count', methods: ['GET', 'POST'])]
    public function __invoke(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse($this->unreadCounts->answer($user));
    }
}
