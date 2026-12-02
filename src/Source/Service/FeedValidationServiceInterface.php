<?php

declare(strict_types=1);

namespace App\Source\Service;

use App\Source\Exception\FeedFetchException;
use App\Source\Exception\InvalidFeedUrlException;
use App\Source\Exception\NotAFeedException;
use App\Source\ValueObject\FeedPreview;

interface FeedValidationServiceInterface
{
    /**
     * Validate a feed URL by fetching, parsing, and extracting preview info.
     *
     * @throws FeedFetchException
     * @throws InvalidFeedUrlException
     * @throws NotAFeedException when the address answers with something else, usually a web page
     */
    public function validate(string $url): FeedPreview;
}
