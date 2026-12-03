<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

/**
 * The parameters of `stream/items/ids` and `stream/contents`: stream `s`, count `n`, continuation `c`, excluded and
 * required streams `xt` and `it`, `ot`/`nt` (unix seconds, compared with the fetch time, both inclusive) and `r=o`
 * for oldest first.
 */
final readonly class StreamQuery
{
    public const int DEFAULT_COUNT = 20;

    /**
     * @param list<StreamId> $exclude
     * @param list<StreamId> $include
     */
    public function __construct(
        public StreamId $stream,
        public int $count = self::DEFAULT_COUNT,
        public ?int $after = null,
        public array $exclude = [],
        public array $include = [],
        public ?int $olderThan = null,
        public ?int $newerThan = null,
        public bool $oldestFirst = false,
    ) {
    }

    /**
     * @throws InvalidStreamException
     */
    public static function fromParameters(RawParameters $parameters, ?string $stream, int $maxCount): self
    {
        $count = self::number($parameters->first('n')) ?? self::DEFAULT_COUNT;

        return new self(
            self::stream($stream),
            min(max($count, 1), $maxCount),
            Continuation::decode($parameters->first('c')),
            array_map(self::stream(...), $parameters->all('xt')),
            array_map(self::stream(...), $parameters->all('it')),
            self::number($parameters->first('ot')),
            self::number($parameters->first('nt')),
            $parameters->first('r') === 'o',
        );
    }

    /**
     * @throws InvalidStreamException
     */
    private static function stream(?string $value): StreamId
    {
        $stream = $value === null ? null : StreamId::parse($value);
        if (! $stream instanceof StreamId) {
            throw InvalidStreamException::unknown($value);
        }

        return $stream;
    }

    private static function number(?string $value): ?int
    {
        return $value !== null && preg_match('/^\d{1,18}$/D', $value) === 1 ? (int) $value : null;
    }
}
