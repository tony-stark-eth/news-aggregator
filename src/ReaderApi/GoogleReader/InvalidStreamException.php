<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class InvalidStreamException extends \InvalidArgumentException implements HttpExceptionInterface
{
    public static function unknown(?string $streamId): self
    {
        return new self($streamId === null ? 'The stream id (s) is missing.' : \sprintf('Unknown stream id "%s".', $streamId));
    }

    public function getStatusCode(): int
    {
        return 400;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return [];
    }
}
