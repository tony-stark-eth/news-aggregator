<?php

declare(strict_types=1);

namespace App\User\Entity;

use App\Article\Entity\Article;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\ValueObject\MuteRuleKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Hides a user's articles that contain a keyword or come from a source or category; the articles stay in the
 * database and still reach alerts, digests and chat. Exactly one of keyword, source and category is set.
 */
#[ORM\Entity]
#[ORM\Table(name: 'mute_rule')]
#[ORM\Index(name: 'idx_mute_rule_user', columns: ['user_id'])]
class MuteRule
{
    public const int KEYWORD_MIN_LENGTH = 2;

    public const int KEYWORD_MAX_LENGTH = 100;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: self::KEYWORD_MAX_LENGTH, nullable: true)]
    private ?string $keyword;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Source $source;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Category $category;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    private function __construct(User $user, ?string $keyword, ?Source $source, ?Category $category, \DateTimeImmutable $createdAt)
    {
        $this->user = $user;
        $this->keyword = $keyword;
        $this->source = $source;
        $this->category = $category;
        $this->createdAt = $createdAt;
    }

    /**
     * @throws \InvalidArgumentException when the keyword is too short or too long, or contains % or _
     */
    public static function forKeyword(User $user, string $keyword, \DateTimeImmutable $createdAt): self
    {
        return new self($user, self::normalizeKeyword($keyword), null, null, $createdAt);
    }

    public static function forSource(User $user, Source $source, \DateTimeImmutable $createdAt): self
    {
        return new self($user, null, $source, null, $createdAt);
    }

    public static function forCategory(User $user, Category $category, \DateTimeImmutable $createdAt): self
    {
        return new self($user, null, null, $category, $createdAt);
    }

    /**
     * Lower case and trimmed; the filter compares it with LIKE, so % and _ would act as wildcards.
     *
     * @throws \InvalidArgumentException
     */
    public static function normalizeKeyword(string $keyword): string
    {
        $normalized = mb_strtolower(trim($keyword));
        $length = mb_strlen($normalized);
        if ($length < self::KEYWORD_MIN_LENGTH || $length > self::KEYWORD_MAX_LENGTH) {
            throw new \InvalidArgumentException(\sprintf(
                'A keyword needs %d to %d characters.',
                self::KEYWORD_MIN_LENGTH,
                self::KEYWORD_MAX_LENGTH,
            ));
        }

        if (str_contains($normalized, '%') || str_contains($normalized, '_')) {
            throw new \InvalidArgumentException('A keyword cannot contain % or _.');
        }

        return $normalized;
    }

    /**
     * The first rule that hides the article, for the "Hidden recently" list on the rules page. The same test as
     * MuteRuleRepository::mutedCondition(), in PHP.
     *
     * @param list<MuteRule> $rules
     */
    public static function firstMatching(array $rules, Article $article): ?self
    {
        foreach ($rules as $rule) {
            if ($rule->matches($article)) {
                return $rule;
            }
        }

        return null;
    }

    public function matches(Article $article): bool
    {
        if ($this->source instanceof Source) {
            return $this->source->getId() === $article->getSource()->getId();
        }

        if ($this->category instanceof Category) {
            return $this->category->getId() === $article->getCategory()?->getId();
        }

        $keyword = (string) $this->keyword;

        return str_contains(mb_strtolower($article->getTitle()), $keyword)
            || str_contains(mb_strtolower($article->getSummary() ?? ''), $keyword);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getKeyword(): ?string
    {
        return $this->keyword;
    }

    public function getSource(): ?Source
    {
        return $this->source;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function kind(): MuteRuleKind
    {
        if ($this->source instanceof Source) {
            return MuteRuleKind::Source;
        }

        return $this->category instanceof Category ? MuteRuleKind::Category : MuteRuleKind::Keyword;
    }

    /**
     * Kind and target in one string ("source:3", "keyword:election"), to refuse a second rule for the same target.
     */
    public function target(): string
    {
        return $this->kind()->value . ':' . ($this->source?->getId() ?? $this->category?->getId() ?? (string) $this->keyword);
    }

    /**
     * What the rule hides, for the list: the keyword, or the name of the source or category.
     */
    public function label(): string
    {
        return $this->source?->getName() ?? $this->category?->getName() ?? (string) $this->keyword;
    }
}
