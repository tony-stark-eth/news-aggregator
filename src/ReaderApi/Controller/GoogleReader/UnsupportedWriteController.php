<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Subscribing, renaming and removing feeds and folders stay in the web app (package 14, out of scope).
 */
final readonly class UnsupportedWriteController
{
    public const string MESSAGE = 'Sources and categories are managed on /sources in the web app; reader apps cannot subscribe, rename or remove them.';

    #[Route(
        '/greader/reader/api/0/{endpoint}',
        name: 'app_greader_unsupported_write',
        requirements: [
            'endpoint' => 'subscription/(?:edit|quickadd)|rename-tag|disable-tag',
        ],
    )]
    public function __invoke(): Response
    {
        return new Response(self::MESSAGE, Response::HTTP_BAD_REQUEST, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
