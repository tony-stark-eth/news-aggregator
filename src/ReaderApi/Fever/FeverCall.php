<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use Symfony\Component\HttpFoundation\Request;

/**
 * What a Fever client asks for in one request: the query flags (`groups`, `feeds`, `items` …), the item paging
 * (`since_id`, `max_id`, `with_ids`) and an optional mark.
 */
final readonly class FeverCall
{
    public const array FLAGS = ['groups', 'feeds', 'favicons', 'items', 'links', 'unread_item_ids', 'saved_item_ids'];

    public const int MAX_ITEMS = 50;

    /**
     * @param list<string> $flags
     * @param list<int>    $withIds
     */
    public function __construct(
        public array $flags = [],
        public ?int $sinceId = null,
        public ?int $maxId = null,
        public array $withIds = [],
        public ?FeverMark $mark = null,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $query = $request->query;

        return new self(
            array_values(array_filter(self::FLAGS, $query->has(...))),
            $query->has('since_id') ? max(0, $query->getInt('since_id')) : null,
            $query->has('max_id') ? max(0, $query->getInt('max_id')) : null,
            self::ids($query->getString('with_ids')),
            FeverMark::fromRequest($request),
        );
    }

    public function wants(string $flag): bool
    {
        return \in_array($flag, $this->flags, true);
    }

    /**
     * @return list<int> at most MAX_ITEMS positive ids, in the given order, without repeats
     */
    private static function ids(string $list): array
    {
        $ids = array_filter(array_map(intval(...), explode(',', $list)), static fn (int $id): bool => $id > 0);

        return \array_slice(array_unique($ids), 0, self::MAX_ITEMS);
    }
}
