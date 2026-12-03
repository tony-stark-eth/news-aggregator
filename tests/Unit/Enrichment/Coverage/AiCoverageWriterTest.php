<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Coverage;

use App\Article\Cluster\CoverageNote;
use App\Article\Entity\Article;
use App\Enrichment\Coverage\AiCoverageWriter;
use App\Enrichment\Coverage\CoveragePrompt;
use App\Enrichment\Coverage\CoverageQualityGate;
use App\Enrichment\Coverage\CoverageText;
use App\Enrichment\Coverage\CoverageVerdict;
use App\Shared\AI\Service\ModelQualityTrackerInterface;
use App\Shared\Entity\Category;
use App\Shared\Service\SettingsServiceInterface;
use App\Source\Entity\Source;
use App\Tests\Support\MockPayload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\AI\Platform\Test\MockPlatformFactory;

#[CoversClass(AiCoverageWriter::class)]
#[UsesClass(CoveragePrompt::class)]
#[UsesClass(CoverageQualityGate::class)]
#[UsesClass(CoverageVerdict::class)]
#[UsesClass(CoverageText::class)]
#[UsesClass(CoverageNote::class)]
final class AiCoverageWriterTest extends TestCase
{
    private const string ANSWER = '{"overview": "They agree.", "sources": [{"article_id": 11, "stresses": "A"}, {"article_id": 12, "omits": "B"}]}';

    /**
     * @var list<string>
     */
    private array $models = [];

    public function testAnAcceptedAnswerIsReturnedWithTheModelThatWroteIt(): void
    {
        $prompts = [];
        $tracker = $this->createMock(ModelQualityTrackerInterface::class);
        $tracker->expects(self::once())->method('recordAcceptance')->with('model/actual');
        $tracker->expects(self::never())->method('recordRejection');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());

        $text = $this->writer($this->platform(self::ANSWER, $prompts, 'model/actual'), $tracker, $logger, ' de, en')->write($this->members());

        self::assertEquals(new CoverageText('They agree.', [
            11 => new CoverageNote('A', null),
            12 => new CoverageNote(null, 'B'),
        ], 'model/actual'), $text);
        self::assertCount(1, $prompts);
        self::assertStringContainsString('Write in German.', $prompts[0]);
        self::assertStringContainsString('Article 11: Wire', $prompts[0]);
        self::assertStringContainsString('Article 12: Radio', $prompts[0]);
        self::assertSame(['openrouter/free'], array_unique($this->models));
    }

    public function testWithoutTheActualModelTheRequestedOneIsCredited(): void
    {
        $prompts = [];
        $tracker = $this->createMock(ModelQualityTrackerInterface::class);
        $tracker->expects(self::once())->method('recordAcceptance')->with('openrouter/free');

        $text = $this->writer($this->platform(self::ANSWER, $prompts), $tracker)->write($this->members());

        self::assertSame('openrouter/free', $text?->model);
    }

    public function testARejectedAnswerStoresNothingAndCountsAgainstTheModel(): void
    {
        $prompts = [];
        $answer = '{"overview": "They agree.", "sources": [{"article_id": 99, "stresses": "A"}]}';
        $tracker = $this->createMock(ModelQualityTrackerInterface::class);
        $tracker->expects(self::once())->method('recordRejection')->with('model/actual');
        $tracker->expects(self::never())->method('recordAcceptance');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with(
            'AI coverage comparison rejected: {reason}',
            self::callback(static fn (array $context): bool => $context === [
                'reason' => 'unknown article',
                'model' => 'model/actual',
                'answer' => mb_substr($answer, 0, 200),
            ]),
        );

        self::assertNull($this->writer($this->platform($answer, $prompts, 'model/actual'), $tracker, $logger)->write($this->members()));
    }

    public function testTheLoggedAnswerIsShortened(): void
    {
        $prompts = [];
        $answer = str_repeat('ä', 250);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with(
            self::anything(),
            self::callback(static fn (array $context): bool => $context['answer'] === str_repeat('ä', 200) && $context['reason'] === 'not a JSON object'),
        );

        self::assertNull($this->writer($this->platform($answer, $prompts), $this->createStub(ModelQualityTrackerInterface::class), $logger)->write($this->members()));
    }

    public function testAFailedCallStoresNothingAndIsLogged(): void
    {
        $platform = $this->createStub(PlatformInterface::class);
        $platform->method('invoke')->willThrowException(new \RuntimeException('Every model failed'));
        $tracker = $this->createMock(ModelQualityTrackerInterface::class);
        $tracker->expects(self::never())->method(self::anything());
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            'AI coverage comparison failed: {error}',
            self::callback(static fn (array $context): bool => $context === [
                'error' => 'Every model failed',
            ]),
        );

        self::assertNull($this->writer($platform, $tracker, $logger)->write($this->members()));
    }

    /**
     * @param list<string> $prompts
     */
    private function platform(string $answer, array &$prompts, ?string $actualModel = null): PlatformInterface
    {
        return MockPlatformFactory::createPlatform(function (Model $model, mixed $payload) use ($answer, &$prompts, $actualModel): TextResult {
            $this->models[] = $model->getName();
            $prompts[] = MockPayload::userPrompt($payload);
            $result = new TextResult($answer);
            if ($actualModel !== null) {
                $result->getMetadata()->add('actual_model', $actualModel);
            }

            return $result;
        });
    }

    private function writer(PlatformInterface $platform, ModelQualityTrackerInterface $tracker, ?LoggerInterface $logger = null, string $languages = 'en'): AiCoverageWriter
    {
        $settings = $this->createStub(SettingsServiceInterface::class);
        $settings->method('getDisplayLanguages')->willReturn($languages);

        return new AiCoverageWriter($platform, $tracker, $settings, $logger ?? $this->createStub(LoggerInterface::class));
    }

    /**
     * @return list<Article>
     */
    private function members(): array
    {
        $category = new Category('World', 'world', 10, '#3B82F6');
        $members = [];
        foreach ([
            11 => 'Wire',
            12 => 'Radio',
        ] as $id => $sourceName) {
            $source = new Source($sourceName, 'https://example.com/' . $sourceName, $category, new \DateTimeImmutable());
            $article = new Article('Storm', 'https://example.com/news/' . $id, $source, new \DateTimeImmutable());
            new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);
            $members[] = $article;
        }

        return $members;
    }
}
