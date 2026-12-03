<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\ReaderApi\Repository\ReaderStreamRepositoryInterface;
use App\ReaderApi\ValueObject\ItemRef;
use App\User\Entity\User;
use Psr\Clock\ClockInterface;

/**
 * Answers `stream/items/ids`, `stream/contents` and `stream/items/contents`. A page holds `n` items; when there are
 * more, `continuation` names the last one.
 */
final readonly class GoogleReaderStreams
{
    public const int MAX_IDS = 10000;

    public const int MAX_CONTENTS = 1000;

    public function __construct(
        private ReaderStreamRepositoryInterface $streamRepository,
        private ArticleRepositoryInterface $articleRepository,
        private GoogleReaderItems $items,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function itemIds(User $user, StreamQuery $query): array
    {
        $refs = $this->streamRepository->findItemRefs($user, $query, $query->count + 1);
        $page = \array_slice($refs, 0, $query->count);

        return [
            'itemRefs' => array_map(static fn (ItemRef $ref): array => [
                'id' => ItemId::of($ref->id)->decimal(),
                'directStreamIds' => [],
                'timestampUsec' => $ref->fetchedAt->format('Uu'),
            ], $page),
            ...$this->continuation(\count($refs), $query, array_last($page)?->id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function contents(User $user, StreamQuery $query, string $streamId): array
    {
        $articles = $this->streamRepository->findArticles($user, $query, $query->count + 1);
        $page = \array_slice($articles, 0, $query->count);

        return [
            'id' => $streamId,
            'updated' => $this->clock->now()->getTimestamp(),
            'items' => $this->items->build($user, $page),
            ...$this->continuation(\count($articles), $query, array_last($page)?->getId()),
        ];
    }

    /**
     * @param list<string> $itemIds long form, decimal or 16 hex digits; unknown and muted ones are left out
     *
     * @return array<string, mixed>
     */
    public function itemContents(User $user, array $itemIds): array
    {
        $ids = [];
        foreach ($itemIds as $itemId) {
            $id = ItemId::parse($itemId)?->id;
            if ($id !== null) {
                $ids[$id] = $id;
            }
        }

        $found = [];
        foreach ($this->articleRepository->findByIds(\array_slice($ids, 0, self::MAX_CONTENTS), $user) as $article) {
            $found[(int) $article->getId()] = $article;
        }

        return [
            'id' => StreamId::READING_LIST,
            'updated' => $this->clock->now()->getTimestamp(),
            'items' => $this->items->build($user, array_values(array_filter(array_map(static fn (int $id): ?Article => $found[$id] ?? null, $ids)))),
        ];
    }

    /**
     * @param int $found the rows found when asking for one more than the page holds
     *
     * @return array{continuation?: string}
     */
    private function continuation(int $found, StreamQuery $query, ?int $lastId): array
    {
        if ($found <= $query->count || $lastId === null) {
            return [];
        }

        return [
            'continuation' => Continuation::encode($lastId),
        ];
    }
}
