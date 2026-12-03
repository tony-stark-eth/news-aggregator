<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use App\ReaderApi\GoogleReader\ClientLogin;
use App\ReaderApi\GoogleReader\RawParameters;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Google Reader's sign-in. The password is an API token, which comes back as `Auth` for the header
 * `Authorization: GoogleLogin auth=<token>`.
 */
final readonly class ClientLoginController
{
    public function __construct(
        private ClientLogin $clientLogin,
    ) {
    }

    #[Route('/greader/accounts/ClientLogin', name: 'app_greader_client_login', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        $parameters = RawParameters::fromRequest($request);
        $token = $parameters->first('Passwd') ?? '';
        if (! $this->clientLogin->check($parameters->first('Email') ?? '', $token)) {
            return $this->text("Error=BadAuthentication\n", Response::HTTP_UNAUTHORIZED);
        }

        return $this->text(\sprintf("SID=%s\nLSID=null\nAuth=%s\n", $token, $token));
    }

    private function text(string $body, int $status = Response::HTTP_OK): Response
    {
        return new Response($body, $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
