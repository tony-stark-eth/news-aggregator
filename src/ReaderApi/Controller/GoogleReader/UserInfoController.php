<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use App\User\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class UserInfoController
{
    #[Route('/greader/reader/api/0/user-info', name: 'app_greader_user_info', methods: ['GET', 'POST'])]
    public function __invoke(#[CurrentUser] User $user): JsonResponse
    {
        $id = (string) $user->getId();

        return new JsonResponse([
            'userId' => $id,
            'userName' => $user->getEmail(),
            'userProfileId' => $id,
            'userEmail' => $user->getEmail(),
        ]);
    }
}
