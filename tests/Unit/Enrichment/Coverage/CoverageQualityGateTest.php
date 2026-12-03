<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Coverage;

use App\Article\Cluster\CoverageNote;
use App\Enrichment\Coverage\CoverageQualityGate;
use App\Enrichment\Coverage\CoverageText;
use App\Enrichment\Coverage\CoverageVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CoverageQualityGate::class)]
#[CoversClass(CoverageVerdict::class)]
#[UsesClass(CoverageText::class)]
#[UsesClass(CoverageNote::class)]
final class CoverageQualityGateTest extends TestCase
{
    private const array MEMBERS = [11, 12, 13];

    public function testAcceptsAnAnswerAndKeepsTheNotesByArticle(): void
    {
        $verdict = $this->check([
            'overview' => '  All agree on the storm.  ',
            'sources' => [
                [
                    'article_id' => 11,
                    'stresses' => ' The ferries. ',
                    'omits' => '',
                ],
                [
                    'article_id' => 13,
                    'stresses' => null,
                    'omits' => 'The death toll.',
                ],
            ],
        ]);

        self::assertNull($verdict->rejection);
        self::assertInstanceOf(CoverageText::class, $verdict->text);
        self::assertSame('All agree on the storm.', $verdict->text->overview);
        self::assertEquals([
            11 => new CoverageNote('The ferries.', null),
            13 => new CoverageNote(null, 'The death toll.'),
        ], $verdict->text->notes);
        self::assertNull($verdict->text->model);
    }

    public function testAMarkdownFenceAroundTheJsonIsTolerated(): void
    {
        $json = json_encode($this->answer(), \JSON_THROW_ON_ERROR);

        self::assertInstanceOf(CoverageText::class, CoverageQualityGate::check("\n```json\n" . $json . "\n```\n", self::MEMBERS)->text);
        self::assertInstanceOf(CoverageText::class, CoverageQualityGate::check('```' . $json . '```', self::MEMBERS)->text);
    }

    /**
     * @return iterable<string, array{int|string}>
     */
    public static function writtenIdProvider(): iterable
    {
        yield 'a number' => [12];
        yield 'digits' => ['12'];
        yield 'in brackets' => ['[12]'];
        yield 'with a hash' => ['#12'];
        yield 'with spaces' => [' [12] '];
    }

    #[DataProvider('writtenIdProvider')]
    public function testArticleIdsAreReadAsModelsWriteThem(int|string $id): void
    {
        $verdict = $this->check($this->answer(sources: [
            [
                'article_id' => 11,
                'stresses' => 'A',
            ],
            [
                'article_id' => $id,
                'stresses' => 'B',
            ],
        ]));

        self::assertInstanceOf(CoverageText::class, $verdict->text);
        self::assertSame([11, 12], array_keys($verdict->text->notes));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejectionProvider(): iterable
    {
        yield 'not JSON' => ['The reports agree.', 'not a JSON object'];
        yield 'a JSON string' => ['"The reports agree."', 'not a JSON object'];
        yield 'no overview' => [self::json([
            'sources' => [],
        ]), 'no overview'];
        yield 'an empty overview' => [self::json([
            'overview' => '   ',
            'sources' => [],
        ]), 'no overview'];
        yield 'an overview that is no text' => [self::json([
            'overview' => 42,
            'sources' => [],
        ]), 'no overview'];
        yield 'an overview of 601 characters' => [self::json([
            'overview' => str_repeat('ä', 601),
            'sources' => [],
        ]), 'overview too long'];
        yield 'no sources' => [self::json([
            'overview' => 'Agree.',
        ]), 'no sources'];
        yield 'sources that are no list' => [self::json([
            'overview' => 'Agree.',
            'sources' => 'all',
        ]), 'no sources'];
        yield 'an article that is no member' => [self::json(self::answer(sources: [[
            'article_id' => 99,
            'stresses' => 'A',
        ]])), 'unknown article'];
        yield 'an entry without id' => [self::json(self::answer(sources: [[
            'stresses' => 'A',
        ]])), 'unknown article'];
        yield 'an entry that is no object' => [self::json(self::answer(sources: ['11'])), 'unknown article'];
        yield 'an id with text before it' => [self::json(self::answer(sources: [[
            'article_id' => 'x11',
            'stresses' => 'A',
        ]])), 'unknown article'];
        yield 'an id with text after it' => [self::json(self::answer(sources: [[
            'article_id' => '11x',
            'stresses' => 'A',
        ]])), 'unknown article'];
        yield 'an id as a fraction' => [self::json(self::answer(sources: [[
            'article_id' => 11.5,
            'stresses' => 'A',
        ], [
            'article_id' => 12,
            'stresses' => 'B',
        ]])), 'unknown article'];
        yield 'an article twice' => [self::json(self::answer(sources: [
            [
                'article_id' => 11,
                'stresses' => 'A',
            ],
            [
                'article_id' => '11',
                'omits' => 'B',
            ],
            [
                'article_id' => 12,
                'stresses' => 'C',
            ],
        ])), 'duplicate article'];
        yield 'stresses of 301 characters' => [self::json(self::answer(sources: [
            [
                'article_id' => 11,
                'stresses' => str_repeat('ü', 301),
            ],
            [
                'article_id' => 12,
                'stresses' => 'B',
            ],
        ])), 'note too long'];
        yield 'omits of 301 characters' => [self::json(self::answer(sources: [
            [
                'article_id' => 11,
                'omits' => str_repeat('ü', 301),
            ],
            [
                'article_id' => 12,
                'stresses' => 'B',
            ],
        ])), 'note too long'];
        yield 'one source' => [self::json(self::answer(sources: [[
            'article_id' => 11,
            'stresses' => 'A',
        ]])), 'too few sources'];
        yield 'two sources, one without notes' => [self::json(self::answer(sources: [
            [
                'article_id' => 11,
                'stresses' => 'A',
            ],
            [
                'article_id' => 12,
                'stresses' => '',
                'omits' => ' ',
            ],
        ])), 'too few sources'];
        yield 'no sources at all' => [self::json(self::answer(sources: [])), 'too few sources'];
    }

    #[DataProvider('rejectionProvider')]
    public function testRejectsAnswersItCannotStore(string $answer, string $reason): void
    {
        $verdict = CoverageQualityGate::check($answer, self::MEMBERS);

        self::assertNull($verdict->text);
        self::assertSame($reason, $verdict->rejection);
    }

    public function testTheLimitsAreCountedInCharacters(): void
    {
        $verdict = $this->check($this->answer(
            overview: str_repeat('ä', CoverageQualityGate::MAX_OVERVIEW_LENGTH),
            sources: [
                [
                    'article_id' => 11,
                    'stresses' => str_repeat('ü', CoverageQualityGate::MAX_NOTE_LENGTH),
                ],
                [
                    'article_id' => 12,
                    'omits' => str_repeat('ü', CoverageQualityGate::MAX_NOTE_LENGTH),
                ],
            ],
        ));

        self::assertInstanceOf(CoverageText::class, $verdict->text);
    }

    public function testNotesThatAreNoTextCountAsNone(): void
    {
        $verdict = $this->check($this->answer(sources: [
            [
                'article_id' => 11,
                'stresses' => 'A',
                'omits' => ['a list'],
            ],
            [
                'article_id' => 12,
                'stresses' => 5,
                'omits' => 'B',
            ],
        ]));

        self::assertInstanceOf(CoverageText::class, $verdict->text);
        self::assertEquals([
            11 => new CoverageNote('A', null),
            12 => new CoverageNote(null, 'B'),
        ], $verdict->text->notes);
    }

    /**
     * @param list<mixed>|null $sources
     *
     * @return array<string, mixed>
     */
    private static function answer(string $overview = 'They agree.', ?array $sources = null): array
    {
        return [
            'overview' => $overview,
            'sources' => $sources ?? [[
                'article_id' => 11,
                'stresses' => 'A',
            ], [
                'article_id' => 12,
                'omits' => 'B',
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $answer
     */
    private static function json(array $answer): string
    {
        return json_encode($answer, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $answer
     */
    private function check(array $answer): CoverageVerdict
    {
        return CoverageQualityGate::check(self::json($answer), self::MEMBERS);
    }
}
