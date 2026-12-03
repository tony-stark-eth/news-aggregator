<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Coverage;

use App\Article\Entity\Article;
use App\Enrichment\Coverage\CoveragePrompt;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CoveragePrompt::class)]
final class CoveragePromptTest extends TestCase
{
    private const string NOW = '2026-12-03 10:00:00+00:00';

    private Category $category;

    protected function setUp(): void
    {
        $this->category = new Category('World', 'world', 10, '#3B82F6');
    }

    public function testTheFirstReportOfEachSourceComesFirst(): void
    {
        $wire = $this->source('Wire');
        $radio = $this->source('Radio');
        $first = $this->article(1, $wire);
        $again = $this->article(2, $wire);
        $other = $this->article(3, $radio);
        $third = $this->article(4, $wire);

        self::assertSame([$first, $other, $again, $third], CoveragePrompt::select([$first, $again, $other, $third]));
    }

    public function testALargeStorySendsTwelveArticles(): void
    {
        $members = [];
        for ($id = 1; $id <= 13; ++$id) {
            $members[] = $this->article($id, $this->source('Source ' . $id));
        }

        self::assertSame(\array_slice($members, 0, 12), CoveragePrompt::select($members));
        self::assertSame(\array_slice($members, 0, 12), CoveragePrompt::select(\array_slice($members, 0, 12)));
    }

    public function testEachArticleIsNamedWithItsNumberSourceTimeHeadlineSummaryAndKeywords(): void
    {
        $article = $this->article(17, $this->source('Wire'), 'Storm closes the harbour');
        $article->setPublishedAt(new \DateTimeImmutable('2026-12-03 08:15:00+00:00'));
        $article->setSummary('The harbour is closed.');
        $article->setContentText('Full text.');
        $article->setKeywords(['storm', 'harbour']);

        self::assertStringContainsString(
            "Article 17: Wire, 2026-12-03 08:15\nHeadline: Storm closes the harbour\nSummary: The harbour is closed.\nKeywords: storm, harbour\n",
            CoveragePrompt::build([$article], 'en'),
        );
    }

    public function testWithoutSummaryTheTextIsSentShortened(): void
    {
        $article = $this->article(17, $this->source('Wire'), 'Storm');
        $article->setContentText(' ' . str_repeat('ä', 400) . 'ö ');

        $prompt = CoveragePrompt::build([$article], 'en');

        self::assertStringContainsString("Article 17: Wire, 2026-12-03 10:00\nHeadline: Storm\nSummary: " . str_repeat('ä', 400) . "\n", $prompt);
        self::assertStringNotContainsString('Keywords:', $prompt);
    }

    public function testWithoutSummaryAndTextOnlyTheHeadlineIsSent(): void
    {
        $article = $this->article(17, $this->source('Wire'), 'Storm');
        $article->setKeywords([]);
        $other = $this->article(18, $this->source('Radio'), 'Gale');

        $prompt = CoveragePrompt::build([$article, $other], 'en');

        self::assertStringContainsString("Headline: Storm\n\nArticle 18: Radio, 2026-12-03 10:00\nHeadline: Gale\n\nRespond", $prompt);
        self::assertStringNotContainsString('Summary:', $prompt);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languageProvider(): iterable
    {
        yield 'English' => ['en', 'Write in English.'];
        yield 'German' => ['de', 'Write in German.'];
        yield 'French' => ['fr', 'Write in French.'];
        yield 'another language' => ['it', 'Write in the language with the code "it".'];
    }

    #[DataProvider('languageProvider')]
    public function testTheAnswerIsAskedForInTheFirstDisplayLanguage(string $language, string $instruction): void
    {
        $prompt = CoveragePrompt::build([$this->article(1, $this->source('Wire'))], $language);

        self::assertStringContainsString($instruction, $prompt);
        self::assertStringContainsString('"article_id" is the' . "\n" . '  number after "Article" as a JSON number', $prompt);
    }

    private function source(string $name): Source
    {
        return new Source($name, 'https://example.com/' . rawurlencode($name), $this->category, new \DateTimeImmutable(self::NOW));
    }

    private function article(int $id, Source $source, string $title = 'Title'): Article
    {
        $article = new Article($title, 'https://example.com/news/' . $id, $source, new \DateTimeImmutable(self::NOW));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }
}
