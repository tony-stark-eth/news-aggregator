<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use App\ReaderApi\GoogleReader\ActionTokenGuard;
use App\ReaderApi\GoogleReader\GoogleReaderMarkAllAsRead;
use App\ReaderApi\GoogleReader\RawParameters;
use App\User\Entity\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class MarkAllAsReadController
{
    public function __construct(
        private ActionTokenGuard $guard,
        private GoogleReaderMarkAllAsRead $markAllAsRead,
    ) {
    }

    #[Route('/greader/reader/api/0/mark-all-as-read', name: 'app_greader_mark_all_as_read', methods: ['POST'])]
    public function __invoke(Request $request, #[CurrentUser] User $user): Response
    {
        $parameters = RawParameters::fromRequest($request);
        $rejection = $this->guard->reject($request, $parameters);
        if ($rejection instanceof Response) {
            return $rejection;
        }

        $this->markAllAsRead->mark($user, $parameters->first('s'), $parameters->first('ts'));

        return new Response('OK', Response::HTTP_OK, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
