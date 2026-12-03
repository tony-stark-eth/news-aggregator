<?php

declare(strict_types=1);

namespace App\Chat\ValueObject;

/**
 * The articles an answer was given from, kept in the assistant message's metadata so a conversation opened from
 * History shows its sources again (#339). Only ids and how each was found are stored; titles come from the article.
 */
final class ChatSources
{
    public const string METADATA_KEY = 'sources';

    /**
     * @param list<array{id: int, searchSource?: string, ...}> $articles
     *
     * @return list<array{id: int, searchSource: string|null}>
     */
    public static function fromArticles(array $articles): array
    {
        return array_map(static fn (array $article): array => [
            'id' => $article['id'],
            'searchSource' => $article['searchSource'] ?? null,
        ], $articles);
    }

    /**
     * Reads what `fromArticles()` stored; anything else (older messages, other shapes) yields no sources.
     *
     * @return list<array{id: int, searchSource: string|null}>
     */
    public static function fromMetadata(mixed $value): array
    {
        if (! \is_array($value)) {
            return [];
        }

        $sources = [];
        foreach ($value as $source) {
            if (! \is_array($source) || ! \is_int($source['id'] ?? null)) {
                continue;
            }

            $searchSource = $source['searchSource'] ?? null;
            $sources[] = [
                'id' => $source['id'],
                'searchSource' => \is_string($searchSource) ? $searchSource : null,
            ];
        }

        return $sources;
    }
}
