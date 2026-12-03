<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final readonly class GoogleReaderUnauthorized implements AuthenticationFailureHandlerInterface, AuthenticationEntryPointInterface
{
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $this->response();
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->response();
    }

    private function response(): Response
    {
        return new Response('Unauthorized', Response::HTTP_UNAUTHORIZED, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
