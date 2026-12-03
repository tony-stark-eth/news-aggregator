<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Shared\Entity\Category;
use App\User\Entity\UserArticleRead;
use App\User\Repository\MuteRuleRepository;

/**
 * The filters of a list, as DQL conditions on another member of a story, for StoryClusterCondition. Each method names
 * the query parameter the list already binds. Immutable: every method returns a new filter.
 */
final readonly class StoryFilter
{
    /**
     * @param list<\Closure(string, string): string> $conditions
     */
    private function __construct(
        private array $conditions,
    ) {
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function unreadFor(string $userParameter): self
    {
        return $this->with(static fn (string $member): string => \sprintf(
            'NOT EXISTS (SELECT 1 FROM %1$s r_%2$s WHERE r_%2$s.article = %2$s AND r_%2$s.user = :%3$s)',
            UserArticleRead::class,
            $member,
            $userParameter,
        ));
    }

    public function notMutedFor(string $userParameter): self
    {
        return $this->with(static fn (string $member): string => MuteRuleRepository::notMutedCondition($member, $userParameter));
    }

    public function inCategory(string $slugParameter): self
    {
        return $this->with(static fn (string $member): string => \sprintf(
            'IDENTITY(%2$s.category) IN (SELECT c_%2$s.id FROM %1$s c_%2$s WHERE c_%2$s.slug = :%3$s)',
            Category::class,
            $member,
            $slugParameter,
        ));
    }

    public function inCategories(string $slugsParameter): self
    {
        return $this->with(static fn (string $member): string => \sprintf(
            'IDENTITY(%2$s.category) IN (SELECT c_%2$s.id FROM %1$s c_%2$s WHERE c_%2$s.slug IN (:%3$s))',
            Category::class,
            $member,
            $slugsParameter,
        ));
    }

    /**
     * The member is in the same category as the listed article (a count grouped by category).
     */
    public function sameCategoryAsList(): self
    {
        return $this->with(static fn (string $member, string $list): string => \sprintf('IDENTITY(%s.category) = IDENTITY(%s.category)', $member, $list));
    }

    public function fetchedAfter(string $sinceParameter): self
    {
        return $this->with(static fn (string $member): string => \sprintf('%s.fetchedAt > :%s', $member, $sinceParameter));
    }

    public function sentimentAtLeast(string $thresholdParameter): self
    {
        return $this->with(static fn (string $member): string => \sprintf('(%1$s.sentimentScore IS NULL OR %1$s.sentimentScore >= :%2$s)', $member, $thresholdParameter));
    }

    public function sentimentAtMost(string $thresholdParameter): self
    {
        return $this->with(static fn (string $member): string => \sprintf('(%1$s.sentimentScore IS NULL OR %1$s.sentimentScore <= :%2$s)', $member, $thresholdParameter));
    }

    /**
     * @return list<string> the conditions for member alias $member of a list with alias $list
     */
    public function conditions(string $member, string $list): array
    {
        return array_map(static fn (\Closure $condition): string => $condition($member, $list), $this->conditions);
    }

    /**
     * @param \Closure(string, string): string $condition
     */
    private function with(\Closure $condition): self
    {
        return new self([...$this->conditions, $condition]);
    }
}
