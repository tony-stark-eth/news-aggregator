<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Entity;

use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\ValueObject\MuteRuleKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MuteRule::class)]
#[CoversClass(MuteRuleKind::class)]
final class MuteRuleTest extends TestCase
{
    private User $user;

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->user = new User('mute@example.com', 'x');
        $this->now = new \DateTimeImmutable('2026-12-03 09:00:00');
    }

    public function testAKeywordRuleKeepsTheKeywordInLowerCase(): void
    {
        $rule = MuteRule::forKeyword($this->user, '  Élection ', $this->now);

        self::assertNull($rule->getId());
        self::assertSame($this->user, $rule->getUser());
        self::assertSame('élection', $rule->getKeyword());
        self::assertNull($rule->getSource());
        self::assertNull($rule->getCategory());
        self::assertSame($this->now, $rule->getCreatedAt());
        self::assertSame(MuteRuleKind::Keyword, $rule->kind());
        self::assertSame('Keyword', $rule->kind()->label());
        self::assertSame('élection', $rule->label());
        self::assertSame('keyword:élection', $rule->target());
    }

    public function testASourceRuleNamesTheSource(): void
    {
        $source = $this->source(7);
        $rule = MuteRule::forSource($this->user, $source, $this->now);

        self::assertSame($source, $rule->getSource());
        self::assertNull($rule->getKeyword());
        self::assertNull($rule->getCategory());
        self::assertSame(MuteRuleKind::Source, $rule->kind());
        self::assertSame('Source', $rule->kind()->label());
        self::assertSame('Loud Feed', $rule->label());
        self::assertSame('source:7', $rule->target());
    }

    public function testACategoryRuleNamesTheCategory(): void
    {
        $category = $this->category(3);
        $rule = MuteRule::forCategory($this->user, $category, $this->now);

        self::assertSame($category, $rule->getCategory());
        self::assertNull($rule->getKeyword());
        self::assertNull($rule->getSource());
        self::assertSame(MuteRuleKind::Category, $rule->kind());
        self::assertSame('Category', $rule->kind()->label());
        self::assertSame('Sport', $rule->label());
        self::assertSame('category:3', $rule->target());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badKeywords(): iterable
    {
        yield 'empty' => ['   ', 'A keyword needs 2 to 100 characters.'];
        yield 'one character' => [' a ', 'A keyword needs 2 to 100 characters.'];
        yield 'too long' => [str_repeat('ä', 101), 'A keyword needs 2 to 100 characters.'];
        yield 'percent' => ['50%', 'A keyword cannot contain % or _.'];
        yield 'underscore' => ['snake_case', 'A keyword cannot contain % or _.'];
    }

    #[DataProvider('badKeywords')]
    public function testABadKeywordIsRefused(string $keyword, string $message): void
    {
        try {
            MuteRule::forKeyword($this->user, $keyword, $this->now);
            self::fail('The keyword was accepted.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
        }
    }

    public function testTheLengthLimitsAreInclusive(): void
    {
        self::assertSame('ab', MuteRule::normalizeKeyword('AB'));
        self::assertSame(str_repeat('ä', 100), MuteRule::normalizeKeyword(str_repeat('Ä', 100)));
    }

    private function source(int $id): Source
    {
        $source = new Source('Loud Feed', 'https://example.com/loud.xml', $this->category(1), $this->now);
        new \ReflectionProperty(Source::class, 'id')->setValue($source, $id);

        return $source;
    }

    private function category(int $id): Category
    {
        $category = new Category('Sport', 'sport', 1, '#000000');
        new \ReflectionProperty(Category::class, 'id')->setValue($category, $id);

        return $category;
    }
}
