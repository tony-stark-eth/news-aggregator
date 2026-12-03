<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * An article's embedding as the TEXT column stores it ("[0.1,0.2,…]", GenerateEmbeddingHandler), with its length
 * computed once, so comparing it with many candidates costs one dot product each.
 */
final readonly class StoryVector
{
    /**
     * @param list<float|int> $values
     */
    private function __construct(
        private array $values,
        private float $norm,
    ) {
    }

    /**
     * The stored text is a JSON array of numbers (pgvector's output too). json_decode parses it in C, about four times
     * faster than splitting and converting each number in PHP, which matters with a thousand candidates per call.
     * Text that is not such an array is an empty vector, which matches nothing.
     */
    public static function fromText(string $text): self
    {
        try {
            $values = json_decode($text, false, 2, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return self::of([]);
        }

        if (! \is_array($values)) {
            return self::of([]);
        }

        /** @var list<float|int> $values pgvector and GenerateEmbeddingHandler write numbers only */
        return self::of($values);
    }

    /**
     * @param list<float|int> $values
     */
    public static function of(array $values): self
    {
        $sum = 0.0;
        foreach ($values as $value) {
            $sum += $value * $value;
        }

        return new self($values, sqrt($sum));
    }

    /**
     * The cosine similarity, or null when the vectors differ in length (another model): no match, not an error.
     * A zero vector is similar to nothing.
     */
    public function cosine(self $other): ?float
    {
        if (\count($this->values) !== \count($other->values)) {
            return null;
        }

        if ($this->norm === 0.0 || $other->norm === 0.0) {
            return 0.0;
        }

        $dot = 0.0;
        foreach ($this->values as $i => $value) {
            $dot += $value * $other->values[$i];
        }

        return $dot / ($this->norm * $other->norm);
    }
}
