<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\User;
use Psr\Clock\ClockInterface;

/**
 * The answer to one Fever API call (https://feedafever.com/api, version 3) of a signed-in user: the mark first, then
 * every part the call asks for. Categories are groups, sources are feeds, articles are items, bookmarks are saved.
 */
final readonly class FeverApi
{
    public const int API_VERSION = 3;

    public function __construct(
        private FeverFeeds $feeds,
        private FeverItems $items,
        private FeverMarker $marker,
        private SourceRepositoryInterface $sourceRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function answer(User $user, FeverCall $call): array
    {
        $idList = $call->mark instanceof FeverMark ? $this->marker->mark($user, $call->mark) : null;
        $answer = [
            'api_version' => self::API_VERSION,
            'auth' => 1,
            'last_refreshed_on_time' => ($this->sourceRepository->findMostRecentFetchedAt() ?? $this->clock->now())->getTimestamp(),
        ];

        return [...$answer, ...$this->feedParts($call), ...$this->itemParts($user, $call, $idList)];
    }

    /**
     * @return array<string, mixed>
     */
    private function feedParts(FeverCall $call): array
    {
        $parts = [];
        if ($call->wants('groups')) {
            $parts['groups'] = $this->feeds->groups();
        }

        if ($call->wants('feeds')) {
            $parts['feeds'] = $this->feeds->feeds();
        }

        if ($call->wants('groups') || $call->wants('feeds')) {
            $parts['feeds_groups'] = $this->feeds->feedsGroups();
        }

        foreach (['favicons', 'links'] as $empty) {
            if ($call->wants($empty)) {
                $parts[$empty] = [];
            }
        }

        return $parts;
    }

    /**
     * @return array<string, mixed>
     */
    private function itemParts(User $user, FeverCall $call, ?string $idList): array
    {
        $parts = $call->wants('items') ? $this->items->items($user, $call) : [];
        if ($call->wants('unread_item_ids') || $idList === 'unread_item_ids') {
            $parts['unread_item_ids'] = $this->items->unreadIds($user);
        }

        if ($call->wants('saved_item_ids') || $idList === 'saved_item_ids') {
            $parts['saved_item_ids'] = $this->items->savedIds($user);
        }

        return $parts;
    }
}
