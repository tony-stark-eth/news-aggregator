<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * Groups articles of different sources about the same event into story clusters.
 */
interface StoryClustererInterface
{
    /**
     * The articles of the last 48 hours, loaded on first use; one set per fetch.
     */
    public function recentCandidates(): StoryCandidateSet;

    /**
     * Puts a stored article into a story when it matches one (or forms a story with a matching article) and returns
     * the cluster id, or null. The article joins $candidates either way; an article that has a cluster keeps it.
     */
    public function cluster(StoryArticle $article, StoryCandidateSet $candidates): ?int;
}
