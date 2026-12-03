<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryTokenizer;
use App\Article\Cluster\StoryTokens;
use App\Shared\Text\StopWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryTokenizer::class)]
#[CoversClass(StoryTokens::class)]
#[UsesClass(StopWords::class)]
final class StoryTokenizerTest extends TestCase
{
    private StoryTokenizer $tokenizer;

    protected function setUp(): void
    {
        $this->tokenizer = new StoryTokenizer();
    }

    public function testLowerCasesSplitsAndCutsWordsToSixCharacters(): void
    {
        self::assertSame(['electi', 'result', 'berlin'], $this->keys($this->tokenizer->tokens('ELECTIONS-Results in Berlin')));
    }

    public function testCutsMultibyteWordsByCharacters(): void
    {
        self::assertSame(['ölprei', 'größte', 'überwa'], $this->keys($this->tokenizer->tokens('ÖLPREIS größter Überwachung')));
    }

    public function testDropsStopWordsAndShortWordsButKeepsNumbersWithTwoDigits(): void
    {
        self::assertSame(['fed', 'rates', 2026, 'chiefs'], $this->keys($this->tokenizer->tokens('The Fed and rates: 2026 is 4 a of chiefs? 7')));
    }

    public function testKeepsTwoDigitNumbersAndDropsSingleDigits(): void
    {
        self::assertSame([45], $this->keys($this->tokenizer->tokens('45 5')));
    }

    public function testThreeCharacterWordsStay(): void
    {
        self::assertSame(['dax', 'ölt'], $this->keys($this->tokenizer->tokens('DAX ÖLT zu')));
    }

    public function testEveryTokenOnce(): void
    {
        self::assertSame([
            'buffet' => true,
        ], $this->tokenizer->tokens('Buffett, buffett! BUFFETT'));
    }

    public function testShortWordsCountCharactersNotBytes(): void
    {
        self::assertSame([], $this->keys($this->tokenizer->tokens('öl Öl')));
    }

    public function testOnlyWholeNumbersAreNumbers(): void
    {
        self::assertSame([], $this->keys($this->tokenizer->tokens('a1 1a')));
    }

    public function testNumbersInOtherScriptsAreNumbers(): void
    {
        self::assertSame(['٤٥'], $this->keys($this->tokenizer->tokens('٤٥ ٥')));
    }

    public function testTokenizesTitleAndKeywordsSeparately(): void
    {
        $tokens = $this->tokenizer->tokenize('Merkel warns AfD', ['Angela Merkel', 'Sachsen-Anhalt']);

        self::assertSame(['merkel', 'warns', 'afd'], $this->keys($tokens->title));
        self::assertSame(['angela', 'merkel', 'sachse', 'anhalt'], $this->keys($tokens->keywords));
        self::assertSame(['merkel', 'warns', 'afd', 'angela', 'sachse', 'anhalt'], $this->keys($tokens->all()));
    }

    public function testAShortLeadBeforeAColonIsARubric(): void
    {
        $tokens = $this->tokenizer->tokenize('+++ Ukraine-Krieg +++: Botschaft in Kiew beschädigt', []);

        self::assertSame(['ukrain', 'krieg', 'botsch', 'kiew', 'beschä'], $this->keys($tokens->title));
        self::assertSame(['botsch', 'kiew', 'beschä'], $this->keys($tokens->headline()));
    }

    public function testFindsTheRubricByCharactersInMultibyteTitles(): void
    {
        $tokens = $this->tokenizer->tokenize('Öl Ära Übel Ötztal: Börse fällt', []);

        self::assertSame(['börse', 'fällt'], $this->keys($tokens->headline()));
    }

    public function testCountsTheRubricWordsByCharacters(): void
    {
        $tokens = $this->tokenizer->tokenize('Ärger Öde Übel Tal: Börse fällt', []);

        self::assertSame($tokens->title, $tokens->headline(), 'four words are no rubric');
    }

    public function testALeadOfThreeWordsIsStillARubric(): void
    {
        $tokens = $this->tokenizer->tokenize('Deutsche Bahn Sicherheit: 45 Millionen', []);

        self::assertSame([45, 'millio'], $this->keys($tokens->headline()));
    }

    public function testALongerLeadIsPartOfTheHeadline(): void
    {
        $tokens = $this->tokenizer->tokenize('Merkel warns AfD Siegmund: vote today', []);

        self::assertSame($tokens->title, $tokens->headline());
    }

    public function testATitleWithoutColonIsAllHeadline(): void
    {
        $tokens = $this->tokenizer->tokenize('Merkel warns against Siegmund', []);

        self::assertSame(['merkel', 'warns', 'siegmu'], $this->keys($tokens->headline()));
    }

    public function testEnglishTitlesNameCapitalisedWordsAcronymsAndNumbers(): void
    {
        $tokens = $this->tokenizer->tokenize('Kanzler meets Macron in Paris: NATO, iPhone and 2026 plans', []);

        self::assertFalse($tokens->nounsCapitalised);
        self::assertSame(['kanzle', 'macron', 'paris', 'nato', 'iphone', 2026], $this->keys($tokens->entities));
    }

    public function testGermanTitlesSkipTheCapitalAtTheStartAfterAColonAndInQuotes(): void
    {
        $tokens = $this->tokenizer->tokenize('Kanzler Merz trifft Macron: Gespräch über „Sicherheit“ und die NATO in Paris', []);

        self::assertTrue($tokens->nounsCapitalised);
        self::assertSame(['merz', 'macron', 'nato', 'paris'], $this->keys($tokens->entities));
    }

    public function testAfterAFullStopANewSentenceStarts(): void
    {
        $tokens = $this->tokenizer->tokenize('Streit im Bundestag. Opposition verlässt den Saal', []);

        self::assertSame(['bundes', 'saal'], $this->keys($tokens->entities));
    }

    public function testLowerCaseWordsNameNothing(): void
    {
        self::assertSame([], $this->tokenizer->tokenize('storm hits the coast', [])->entities);
    }

    public function testUmlautsMarkAGermanTitle(): void
    {
        self::assertTrue($this->tokenizer->tokenize('Grüne Woche beginnt', [])->nounsCapitalised);
        self::assertSame(['woche'], $this->keys($this->tokenizer->tokenize('Grüne Woche beginnt', [])->entities));
        self::assertFalse($this->tokenizer->tokenize('Green week begins', [])->nounsCapitalised);
        self::assertTrue($this->tokenizer->tokenize('ÄRGER WOCHE', [])->nounsCapitalised, 'upper-case umlauts too');
    }

    /**
     * @param array<array-key, true> $tokens
     *
     * @return list<array-key>
     */
    private function keys(array $tokens): array
    {
        return array_keys($tokens);
    }
}
