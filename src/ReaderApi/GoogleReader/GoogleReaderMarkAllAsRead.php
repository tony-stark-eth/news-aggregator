<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use App\ReaderApi\Repository\ReaderArticleRepositoryInterface;
use App\ReaderApi\ValueObject\ReadBefore;
use App\User\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * `mark-all-as-read`: the reading list, a feed or a label read up to `ts` (the fetch time, inclusive), in one
 * statement through Fever's "read before". Mute rules do not matter here, like "Mark all read".
 */
final readonly class GoogleReaderMarkAllAsRead
{
    /**
     * A `ts` below this is in seconds (until the year 5138), from it on in microseconds as Google Reader wrote it.
     */
    public const int SECONDS_LIMIT = 100_000_000_000;

    public function __construct(
        private ReaderArticleRepositoryInterface $readerRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param string|null $timestamp `ts`; without it, now
     *
     * @throws InvalidStreamException  for streams other than the reading list, a feed or a label
     * @throws BadRequestHttpException for a `ts` that is not a number
     *
     * @return int the number of articles marked
     */
    public function mark(User $user, ?string $streamId, ?string $timestamp): int
    {
        $stream = $streamId === null ? null : StreamId::parse($streamId);
        $before = $this->before($timestamp);
        $scope = match ($stream?->type) {
            StreamType::ReadingList => ReadBefore::all($before),
            StreamType::Feed => ReadBefore::source((int) $stream->feedId, $before),
            StreamType::Label => ReadBefore::label((string) $stream->label, $before),
            default => throw InvalidStreamException::unknown($streamId),
        };

        return $this->readerRepository->markReadBefore($user, $scope, $this->clock->now());
    }

    private function before(?string $timestamp): \DateTimeImmutable
    {
        $now = $this->clock->now();
        if ($timestamp === null || $timestamp === '') {
            return $now;
        }

        if (preg_match('/^\d{1,18}$/D', $timestamp) !== 1) {
            throw new BadRequestHttpException('The timestamp (ts) must be a number of microseconds.');
        }

        $value = (int) $timestamp;

        return $now->setTimestamp($value < self::SECONDS_LIMIT ? $value : intdiv($value, 1_000_000));
    }
}
