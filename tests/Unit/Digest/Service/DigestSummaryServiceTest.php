<?php

declare(strict_types=1);

namespace App\Tests\Unit\Digest\Service;

use App\Article\Entity\Article;
use App\Article\ValueObject\ArticleCollection;
use App\Digest\Service\DigestSummaryService;
use App\Digest\ValueObject\GroupedArticles;
use App\Shared\AI\Service\AiAvailabilityInterface;
use App\Shared\Service\SettingsServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\AI\Platform\PlatformInterface;

#[CoversClass(DigestSummaryService::class)]
final class DigestSummaryServiceTest extends TestCase
{
    public function testWithoutAiTheRuleBasedDigestIsBuiltWithoutCallingThePlatform(): void
    {
        $platform = $this->createMock(PlatformInterface::class);
        $platform->expects(self::never())->method('invoke');

        $digest = $this->service($platform, aiAvailable: false)->generate($this->grouped());

        self::assertStringContainsString('=== TECH ===', $digest);
        self::assertStringContainsString('Article One', $digest);
        self::assertStringContainsString('https://example.com/one', $digest);
    }

    public function testWithAiThePlatformIsAskedAndAFailureFallsBackToTheRuleBasedDigest(): void
    {
        $platform = $this->createMock(PlatformInterface::class);
        $platform->expects(self::once())->method('invoke')->willThrowException(new \RuntimeException('no model'));

        $digest = $this->service($platform, aiAvailable: true)->generate($this->grouped());

        self::assertStringContainsString('=== TECH ===', $digest);
    }

    private function service(PlatformInterface $platform, bool $aiAvailable): DigestSummaryService
    {
        $aiAvailability = $this->createStub(AiAvailabilityInterface::class);
        $aiAvailability->method('isAvailable')->willReturn($aiAvailable);

        return new DigestSummaryService($platform, $this->createStub(SettingsServiceInterface::class), new NullLogger(), $aiAvailability);
    }

    private function grouped(): GroupedArticles
    {
        $article = $this->createStub(Article::class);
        $article->method('getTitle')->willReturn('Article One');
        $article->method('getSummary')->willReturn('Summary one');
        $article->method('getUrl')->willReturn('https://example.com/one');

        return new GroupedArticles([
            'tech' => new ArticleCollection([$article]),
        ]);
    }
}
