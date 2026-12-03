<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use App\ReaderApi\Repository\ReaderStreamRepositoryInterface;
use App\ReaderApi\ValueObject\UnreadCount;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\User;

/**
 * `unread-count`: the user's unread articles per feed, per label (the sources' categories) and in the reading list,
 * without muted ones. `max` is the reading list's count.
 */
final readonly class GoogleReaderUnreadCounts
{
    public function __construct(
        private ReaderStreamRepositoryInterface $streamRepository,
        private SourceRepositoryInterface $sourceRepository,
    ) {
    }

    /**
     * @return array{max: int, unreadcounts: list<array{id: string, count: int, newestItemTimestampUsec: string}>}
     */
    public function answer(User $user): array
    {
        $feeds = $this->streamRepository->countUnreadBySource($user);
        $rows = array_map(static fn (UnreadCount $feed): array => self::row(StreamId::feed($feed->sourceId), [$feed]), $feeds);
        foreach ($this->byLabel($feeds) as $label => $counts) {
            $rows[] = self::row($label, $counts);
        }

        $readingList = self::row(StreamId::READING_LIST, $feeds);
        $rows[] = $readingList;

        return [
            'max' => $readingList['count'],
            'unreadcounts' => $rows,
        ];
    }

    /**
     * @param list<UnreadCount> $feeds
     *
     * @return array<string, list<UnreadCount>>
     */
    private function byLabel(array $feeds): array
    {
        $labels = [];
        foreach ($this->sourceRepository->findAll() as $source) {
            $labels[(int) $source->getId()] = StreamId::label($source->getCategory()->getName());
        }

        $byLabel = [];
        foreach ($feeds as $feed) {
            if (isset($labels[$feed->sourceId])) {
                $byLabel[$labels[$feed->sourceId]][] = $feed;
            }
        }

        return $byLabel;
    }

    /**
     * @param list<UnreadCount> $counts
     *
     * @return array{id: string, count: int, newestItemTimestampUsec: string}
     */
    private static function row(string $id, array $counts): array
    {
        $newest = 0;
        $count = 0;
        foreach ($counts as $unread) {
            $count += $unread->count;
            $newest = max($newest, $unread->newest->getTimestamp());
        }

        return [
            'id' => $id,
            'count' => $count,
            'newestItemTimestampUsec' => (string) ($newest * 1_000_000),
        ];
    }
}
