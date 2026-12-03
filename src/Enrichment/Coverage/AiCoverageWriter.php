<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

use App\Article\Entity\Article;
use App\Shared\AI\Service\ModelQualityTrackerInterface;
use App\Shared\Service\SettingsServiceInterface;
use Psr\Log\LoggerInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;

/**
 * One call through the failover chain (on ai.platform.app), checked by CoverageQualityGate. A failed call or a
 * rejected answer stores nothing; the story page keeps the rule-based comparison. Accepted and rejected answers count
 * toward the model's quality in the enrichment category.
 */
final readonly class AiCoverageWriter implements CoverageWriterInterface
{
    private const string MODEL = 'openrouter/free';

    public function __construct(
        private PlatformInterface $platform,
        private ModelQualityTrackerInterface $qualityTracker,
        private SettingsServiceInterface $settings,
        private LoggerInterface $logger,
    ) {
    }

    public function write(array $members): ?CoverageText
    {
        $sent = CoveragePrompt::select($members);
        $language = trim(explode(',', $this->settings->getDisplayLanguages())[0]);

        try {
            $result = $this->platform->invoke(self::MODEL, new MessageBag(Message::ofUser(CoveragePrompt::build($sent, $language))));
            $answer = $result->asText();
            $model = $result->getMetadata()->get('actual_model', self::MODEL);
        } catch (\Throwable $e) {
            $this->logger->warning('AI coverage comparison failed: {error}', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $model = \is_string($model) ? $model : self::MODEL;
        $verdict = CoverageQualityGate::check($answer, array_map(static fn (Article $article): int => (int) $article->getId(), $sent));
        if (! $verdict->text instanceof CoverageText) {
            $this->qualityTracker->recordRejection($model);
            $this->logger->info('AI coverage comparison rejected: {reason}', [
                'reason' => $verdict->rejection,
                'model' => $model,
                'answer' => mb_substr($answer, 0, 200),
            ]);

            return null;
        }

        $this->qualityTracker->recordAcceptance($model);

        return $verdict->text->writtenBy($model);
    }
}
