<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleReaderStreams;
use App\ReaderApi\GoogleReader\RawParameters;
use App\ReaderApi\GoogleReader\StreamQuery;
use App\User\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class StreamItemIdsController
{
    public function __construct(
        private GoogleReaderStreams $streams,
    ) {
    }

    #[Route('/greader/reader/api/0/stream/items/ids', name: 'app_greader_stream_item_ids', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $parameters = RawParameters::fromRequest($request);
        $query = StreamQuery::fromParameters($parameters, $parameters->first('s'), GoogleReaderStreams::MAX_IDS);

        return new JsonResponse($this->streams->itemIds($user, $query));
    }
}
