<?php

declare(strict_types=1);

namespace App\ReaderApi\Controller\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleReaderStreams;
use App\ReaderApi\GoogleReader\RawParameters;
use App\ReaderApi\GoogleReader\StreamId;
use App\ReaderApi\GoogleReader\StreamQuery;
use App\User\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The stream comes in the path (URL-encoded or not) or as `s`; without either it is the reading list.
 */
final readonly class StreamContentsController
{
    public function __construct(
        private GoogleReaderStreams $streams,
    ) {
    }

    #[Route('/greader/reader/api/0/stream/contents', name: 'app_greader_stream_contents_query', methods: ['GET', 'POST'])]
    #[Route('/greader/reader/api/0/stream/contents/{streamId}', name: 'app_greader_stream_contents', requirements: [
        'streamId' => Requirement::CATCH_ALL,
    ], methods: ['GET', 'POST'])]
    public function __invoke(Request $request, #[CurrentUser] User $user, ?string $streamId = null): JsonResponse
    {
        $parameters = RawParameters::fromRequest($request);
        $stream = $streamId ?? $parameters->first('s') ?? StreamId::READING_LIST;
        $query = StreamQuery::fromParameters($parameters, $stream, GoogleReaderStreams::MAX_CONTENTS);

        return new JsonResponse($this->streams->contents($user, $query, $stream));
    }
}
