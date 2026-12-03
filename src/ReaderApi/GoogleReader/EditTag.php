<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

/**
 * The form of `edit-tag`: items `i` (repeated), tags to add `a` and to remove `r`. Only the states read, starred and
 * kept-unread (added: unread) change anything; labels and `tracking-*` states are ignored, since an article's label
 * is its source's category. Removals are applied before additions, so an addition wins a contradiction.
 */
final readonly class EditTag
{
    private const string STATE_PATTERN = '#^user/(?:-|\d{1,18})/state/com\.google/(read|starred|kept-unread)$#D';

    /**
     * @param list<int> $itemIds distinct article ids, unparsable ones left out
     * @param bool|null $read    null: unchanged
     * @param bool|null $starred null: unchanged
     */
    private function __construct(
        public array $itemIds,
        public ?bool $read,
        public ?bool $starred,
    ) {
    }

    public static function fromParameters(RawParameters $parameters): self
    {
        $ids = [];
        foreach ($parameters->all('i') as $value) {
            $id = ItemId::parse($value)?->id;
            if ($id !== null) {
                $ids[$id] = $id;
            }
        }

        $states = [
            'read' => null,
            'starred' => null,
        ];
        foreach ([
            'r' => false,
            'a' => true,
        ] as $name => $add) {
            foreach ($parameters->all($name) as $tag) {
                $states = self::apply($states, $tag, $add);
            }
        }

        return new self(array_values($ids), $states['read'], $states['starred']);
    }

    public function changesNothing(): bool
    {
        return $this->itemIds === [] || ($this->read === null && $this->starred === null);
    }

    /**
     * @param array{read: bool|null, starred: bool|null} $states
     *
     * @return array{read: bool|null, starred: bool|null}
     */
    private static function apply(array $states, string $tag, bool $add): array
    {
        $state = preg_match(self::STATE_PATTERN, $tag, $match) === 1 ? $match[1] : null;

        return match (true) {
            $state === 'read' => [
                ...$states,
                'read' => $add,
            ],
            $state === 'starred' => [
                ...$states,
                'starred' => $add,
            ],
            $state === 'kept-unread' && $add => [
                ...$states,
                'read' => false,
            ],
            default => $states,
        };
    }
}
