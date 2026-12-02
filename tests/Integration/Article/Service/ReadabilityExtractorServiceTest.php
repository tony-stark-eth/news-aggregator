<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article\Service;

use App\Article\Service\ReadabilityExtractorService;
use App\Article\Service\ReadabilityExtractorServiceInterface;
use App\Article\ValueObject\ReadabilityResult;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Runs the extractor with the configured full-text sanitizer (#273).
 */
#[CoversClass(ReadabilityExtractorService::class)]
final class ReadabilityExtractorServiceTest extends KernelTestCase
{
    public function testKeepsAnArticleThatSitsInCustomElements(): void
    {
        $paragraphs = str_repeat('<p>Der legendäre Investor ist im Alter von 96 Jahren gestorben, teilte seine Firma mit.</p>', 10);

        $result = $this->extract($this->page('<app-article _ngcontent-ng-c1="" ngh="3"><hmg-rich-text>' . $paragraphs . '</hmg-rich-text></app-article>'));

        self::assertTrue($result->success);
        self::assertStringContainsString('Der legendäre Investor ist im Alter von 96 Jahren gestorben', (string) $result->textContent);
        self::assertStringNotContainsString('app-article', (string) $result->htmlContent);
    }

    public function testKeepsTheEndOfALongArticle(): void
    {
        $paragraphs = str_repeat('<p>' . str_repeat('Ein langer Absatz über die Märkte. ', 20) . '</p>', 40);

        $result = $this->extract($this->page('<article>' . $paragraphs . '<p>Das ist der letzte Satz.</p></article>'));

        self::assertGreaterThan(20_000, \strlen($paragraphs), 'the article passes the default input limit of the sanitizer');
        self::assertTrue($result->success);
        self::assertStringEndsWith('Das ist der letzte Satz.', (string) $result->textContent);
    }

    private function extract(string $html): ReadabilityResult
    {
        $extractor = self::getContainer()->get(ReadabilityExtractorServiceInterface::class);

        return $extractor->extract($html, 'https://www.example.com/artikel/1');
    }

    private function page(string $body): string
    {
        return '<!DOCTYPE html><html><head><title>Artikel</title></head><body><h1>Artikel</h1>' . $body . '</body></html>';
    }
}
