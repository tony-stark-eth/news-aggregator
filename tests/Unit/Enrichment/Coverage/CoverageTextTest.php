<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Coverage;

use App\Article\Cluster\CoverageNote;
use App\Enrichment\Coverage\CoverageText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CoverageText::class)]
#[UsesClass(CoverageNote::class)]
final class CoverageTextTest extends TestCase
{
    public function testTheStoredFormRoundTrips(): void
    {
        $text = new CoverageText('They agree.', [
            11 => new CoverageNote('The ferries.', null),
            12 => new CoverageNote(null, 'The toll.'),
        ])->writtenBy('model/a');

        $stored = $text->toArray();

        self::assertSame([
            'overview' => 'They agree.',
            'sources' => [
                [
                    'article_id' => 11,
                    'stresses' => 'The ferries.',
                    'omits' => null,
                ],
                [
                    'article_id' => 12,
                    'stresses' => null,
                    'omits' => 'The toll.',
                ],
            ],
            'model' => 'model/a',
        ], $stored);
        self::assertEquals($text, CoverageText::fromStored($stored));
    }

    public function testWrittenByKeepsTheText(): void
    {
        $text = new CoverageText('They agree.', [
            11 => new CoverageNote('A', 'B'),
        ]);

        $written = $text->writtenBy('model/b');

        self::assertSame('model/b', $written->model);
        self::assertSame('They agree.', $written->overview);
        self::assertSame($text->notes, $written->notes);
        self::assertNull($text->model);
    }

    public function testAStoredTextWithoutModelOrNotesIsRead(): void
    {
        $text = CoverageText::fromStored([
            'overview' => 'They agree.',
            'sources' => [[
                'article_id' => 11,
            ]],
            'model' => 7,
        ]);

        self::assertInstanceOf(CoverageText::class, $text);
        self::assertEquals([
            11 => new CoverageNote(null, null),
        ], $text->notes);
        self::assertNull($text->model);
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null}>
     */
    public static function malformedProvider(): iterable
    {
        yield 'nothing stored' => [null];
        yield 'no overview' => [[
            'sources' => [],
        ]];
        yield 'an empty overview' => [[
            'overview' => ' ',
            'sources' => [],
        ]];
        yield 'an overview that is no text' => [[
            'overview' => ['a'],
            'sources' => [],
        ]];
        yield 'no sources' => [[
            'overview' => 'They agree.',
        ]];
        yield 'sources that are no list' => [[
            'overview' => 'They agree.',
            'sources' => 'all',
        ]];
        yield 'a source that is no object' => [[
            'overview' => 'They agree.',
            'sources' => [11],
        ]];
        yield 'an id that is no number' => [[
            'overview' => 'They agree.',
            'sources' => [[
                'article_id' => '11',
            ]],
        ]];
        yield 'stresses that are no text' => [[
            'overview' => 'They agree.',
            'sources' => [[
                'article_id' => 11,
                'stresses' => 1,
            ]],
        ]];
        yield 'omits that are no text' => [[
            'overview' => 'They agree.',
            'sources' => [[
                'article_id' => 11,
                'omits' => false,
            ]],
        ]];
    }

    /**
     * @param array<string, mixed>|null $stored
     */
    #[DataProvider('malformedProvider')]
    public function testAMalformedStoredTextIsIgnored(?array $stored): void
    {
        self::assertNull(CoverageText::fromStored($stored));
    }
}
