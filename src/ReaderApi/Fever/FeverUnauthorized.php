<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Fever clients expect HTTP 200 with `auth: 0` when the key is wrong, not a 401: failure handler of the `fever`
 * firewall. It is its entry point too, so a denial there still has a Fever body (the kernel makes that one a 403;
 * FeverController answers a request without a key itself).
 */
final readonly class FeverUnauthorized implements AuthenticationFailureHandlerInterface, AuthenticationEntryPointInterface
{
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        return $this->response();
    }

    public function start(Request $request, ?AuthenticationException $authException = null): JsonResponse
    {
        return $this->response();
    }

    private function response(): JsonResponse
    {
        return new JsonResponse([
            'api_version' => FeverApi::API_VERSION,
            'auth' => 0,
        ]);
    }
}
