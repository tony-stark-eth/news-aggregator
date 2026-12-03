<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

/**
 * A Google Reader stream: `user/-/state/com.google/{reading-list,read,starred}`, `feed/<source id>` or
 * `user/-/label/<category name>`. Clients may name the user (`user/<id>/…`) instead of `-`.
 */
final readonly class StreamId
{
    public const string READING_LIST = 'user/-/state/com.google/reading-list';

    public const string READ = 'user/-/state/com.google/read';

    public const string STARRED = 'user/-/state/com.google/starred';

    private function __construct(
        public StreamType $type,
        public ?int $feedId = null,
        public ?string $label = null,
    ) {
    }

    public static function parse(string $value): ?self
    {
        if (preg_match('#^feed/(\d{1,18})$#D', $value, $feed) === 1) {
            $feedId = (int) $feed[1];

            return $feedId > 0 ? new self(StreamType::Feed, feedId: $feedId) : null;
        }

        if (preg_match('#^user/(?:-|\d{1,18})/label/(.+)#s', $value, $label) === 1) {
            return new self(StreamType::Label, label: $label[1]);
        }

        if (preg_match('#^user/(?:-|\d{1,18})/state/com\.google/(reading-list|read|starred)$#D', $value, $state) !== 1) {
            return null;
        }

        return new self(StreamType::from($state[1]));
    }

    public static function feed(int $sourceId): string
    {
        return 'feed/' . $sourceId;
    }

    public static function label(string $name): string
    {
        return 'user/-/label/' . $name;
    }
}
