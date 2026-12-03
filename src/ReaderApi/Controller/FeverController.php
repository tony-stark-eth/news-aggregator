<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller;

use App\ReaderApi\Fever\FeverApi;
use App\ReaderApi\Fever\FeverCall;
use App\User\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The Fever API for reader apps (firewall `fever`, docs/todo/package-14-reader-apps.md, step 1). Clients post their
 * `api_key` to `/fever/?api&…`. The path is public in access_control: this controller answers a request without a
 * key with `auth: 0` and HTTP 200 (FeverUnauthorized answers a wrong key the same way).
 */
final readonly class FeverController
{
    public function __construct(
        private ControllerHelper $controller,
        private FeverApi $api,
    ) {
    }

    #[Route('/fever', name: 'app_fever_bare', methods: ['GET', 'POST'])]
    #[Route('/fever/', name: 'app_fever', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User || ! $this->controller->isGranted('ROLE_ADMIN')) {
            return new JsonResponse([
                'api_version' => FeverApi::API_VERSION,
                'auth' => 0,
            ]);
        }

        if (! $request->query->has('api')) {
            return new JsonResponse([
                'error' => 'Fever API calls need the "api" query parameter, e.g. /fever/?api&items.',
            ], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($this->api->answer($user, FeverCall::fromRequest($request)));
    }
}
