<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleReaderStreams;
use App\ReaderApi\GoogleReader\RawParameters;
use App\User\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class StreamItemContentsController
{
    public function __construct(
        private GoogleReaderStreams $streams,
    ) {
    }

    #[Route('/greader/reader/api/0/stream/items/contents', name: 'app_greader_stream_item_contents', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse($this->streams->itemContents($user, RawParameters::fromRequest($request)->all('i')));
    }
}
