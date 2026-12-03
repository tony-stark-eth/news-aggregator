<?php

declare(strict_types=1);

namespace App\Shared\AI\Platform;

use App\Shared\AI\Service\ModelCallRecorderInterface;
use App\Shared\Service\QueueDepthServiceInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\AI\Platform\Exception\RateLimitExceededException;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\ModelCatalog\ModelCatalogInterface;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\Component\Clock\NativeClock;

/**
 * A PlatformInterface decorator that tries multiple models in sequence
 * on a single underlying platform. If the requested model fails, it
 * falls through a configured list of fallback models.
 *
 * Queue-aware routing: when the enrichment queue is deep, free models
 * are skipped partially or entirely to accelerate processing via paid models.
 *
 * This complements Symfony's FailoverPlatform (which chains platforms,
 * not models) for the case where one provider offers multiple free models.
 */
final readonly class ModelFailoverPlatform implements PlatformInterface
{
    /**
     * Cooldown key of the account's free-model quota
     */
    public const string FREE_TIER = 'openrouter:free-tier';

    public const int DEFAULT_COOLDOWN_SECONDS = 60;

    /**
     * The daily quota resets once a day; probing it hourly costs one request an hour
     */
    public const int DAILY_QUOTA_COOLDOWN_SECONDS = 3600;

    public const int MAX_COOLDOWN_SECONDS = 86400;

    /**
     * @var list<string>
     */
    private array $fallbackModels;

    /**
     * @param list<string> $fallbackModels Models to try after the requested model fails
     * @param string $paidFallbackModel Optional paid model appended after free models (from OPENROUTER_PAID_FALLBACK_MODEL env var)
     * @param int $queueAccelerateThreshold Above this depth, try primary free model only then skip to paid
     * @param int $queueSkipFreeThreshold Above this depth, skip free models entirely and use paid directly
     * @param ?ModelCooldownInterface $cooldown Skips rate-limited models across requests and processes
     * @param string $primaryModel When set, replaces the model the caller asks for: an own endpoint (AiEndpoint)
     *                             does not know OpenRouter's model names
     * @param ?ModelCallRecorderInterface $callRecorder Records the duration of each call per model (/stats/ai)
     */
    public function __construct(
        private PlatformInterface $innerPlatform,
        array $fallbackModels = [],
        private string $paidFallbackModel = '',
        private LoggerInterface $logger = new NullLogger(),
        private ?QueueDepthServiceInterface $queueDepthService = null,
        private int $queueAccelerateThreshold = 20,
        private int $queueSkipFreeThreshold = 50,
        private ?ModelCooldownInterface $cooldown = null,
        private string $primaryModel = '',
        private ?ModelCallRecorderInterface $callRecorder = null,
        private ClockInterface $clock = new NativeClock(),
    ) {
        if ($this->paidFallbackModel !== '') {
            $fallbackModels[] = $this->paidFallbackModel;
        }
        $this->fallbackModels = $fallbackModels;
    }

    public function invoke(Model|string $model, object|array|string $input, array $options = []): DeferredResult
    {
        // The chain is a list of model names, so a Model object contributes its name
        $requestedModel = $model instanceof Model ? $model->getName() : $model;
        $modelsToTry = $this->resolveModelChain($this->primaryModel !== '' ? $this->primaryModel : $requestedModel);
        $lastException = new RateLimitExceededException(null, 'Every model of the failover chain is cooling down after a rate limit.');
        $freeTierLimited = false;

        foreach ($modelsToTry as $candidateModel) {
            if ($this->isCoolingDown($candidateModel, $freeTierLimited)) {
                $this->logger->debug('Model {model} skipped: cooling down after a rate limit', [
                    'model' => $candidateModel,
                ]);

                continue;
            }

            try {
                return $this->attempt($candidateModel, $input, $options);
            } catch (\Throwable $e) {
                $lastException = $e;
                $freeTierLimited = $this->recordFailure($candidateModel, $e) || $freeTierLimited;
            }
        }

        throw $lastException;
    }

    public function getModelCatalog(): ModelCatalogInterface
    {
        return $this->innerPlatform->getModelCatalog();
    }

    /**
     * One call to one model, recorded with its duration
     *
     * @param non-empty-string $model
     * @param array<mixed>|string|object $input
     * @param array<string, mixed> $options
     */
    private function attempt(string $model, object|array|string $input, array $options): DeferredResult
    {
        $startedAt = $this->clock->now();
        try {
            $result = $this->innerPlatform->invoke($model, $input, $options);
            // Force eager evaluation — DeferredResult throws when the result is read, not on invoke().
            // getResult() and not asText(): a tool call is a valid answer, not a failure.
            $result->getResult();
        } catch (\Throwable $e) {
            $this->recordCall($model, $startedAt, false);

            throw $e;
        }

        // Capture the actual model used (OpenRouter resolves openrouter/free to a real model)
        $actualModel = $result->getRawResult()->getData()['model'] ?? $model;
        $result->getMetadata()->add('actual_model', $actualModel);
        $this->recordCall(\is_string($actualModel) && $actualModel !== '' ? $actualModel : $model, $startedAt, true);

        return $result;
    }

    private function recordCall(string $model, \DateTimeImmutable $startedAt, bool $succeeded): void
    {
        $this->callRecorder?->record($model, $this->milliseconds($this->clock->now()) - $this->milliseconds($startedAt), $succeeded);
    }

    private function milliseconds(\DateTimeImmutable $time): int
    {
        return $time->getTimestamp() * 1000 + intdiv((int) $time->format('u'), 1000);
    }

    /**
     * @return bool whether the failure limits the whole free tier
     */
    private function recordFailure(string $model, \Throwable $e): bool
    {
        $this->logger->info('Model {model} failed, trying next: {error}', [
            'model' => $model,
            'error' => $e->getMessage(),
        ]);

        return $e instanceof RateLimitExceededException && $this->recordRateLimit($model, $e);
    }

    /**
     * A free model is skipped while it, or the whole free tier of the account, cools down.
     */
    private function isCoolingDown(string $model, bool $freeTierLimited): bool
    {
        if ($this->isFreeModel($model) && ($freeTierLimited || ($this->cooldown?->isCoolingDown(self::FREE_TIER) ?? false))) {
            return true;
        }

        return $this->cooldown?->isCoolingDown($model) ?? false;
    }

    /**
     * OpenRouter answers 429 for two reasons. The account's free-model quota ("free-models-per-min",
     * "free-models-per-day") covers every free model but no paid one, so the rest of the free chain is skipped
     * and the paid fallback is still tried. Any other 429 (a provider rate-limiting one model upstream) covers
     * only that model, so the chain goes on with the next one.
     *
     * @return bool whether the free tier as a whole is limited
     */
    private function recordRateLimit(string $model, RateLimitExceededException $e): bool
    {
        $message = $e->getMessage();
        if (str_contains($message, 'free-models-per-')) {
            $seconds = $this->cooldownSeconds($e, str_contains($message, 'free-models-per-day') ? self::DAILY_QUOTA_COOLDOWN_SECONDS : self::DEFAULT_COOLDOWN_SECONDS);
            $this->cooldown?->coolDown(self::FREE_TIER, $seconds);
            $this->logger->warning('Free model quota of the account reached, free models skipped for {seconds} s', [
                'seconds' => $seconds,
            ]);

            return true;
        }

        $this->cooldown?->coolDown($model, $this->cooldownSeconds($e, self::DEFAULT_COOLDOWN_SECONDS));

        return false;
    }

    /**
     * @param positive-int $default
     *
     * @return positive-int
     */
    private function cooldownSeconds(RateLimitExceededException $e, int $default): int
    {
        $retryAfter = $e->getRetryAfter();
        if ($retryAfter === null || $retryAfter < 1) {
            return $default;
        }

        return min($retryAfter, self::MAX_COOLDOWN_SECONDS);
    }

    private function isFreeModel(string $model): bool
    {
        return $model === 'openrouter/free' || str_ends_with($model, ':free');
    }

    /**
     * Build the model chain based on queue depth.
     *
     * - queue < accelerateThreshold: normal (primary + all fallbacks + paid)
     * - queue >= accelerateThreshold and < skipFreeThreshold: primary free only, then paid
     * - queue >= skipFreeThreshold: paid model only
     *
     * @param non-empty-string $primaryModel
     *
     * @return list<non-empty-string>
     */
    private function resolveModelChain(string $primaryModel): array
    {
        /** @var list<non-empty-string> $fullChain */
        $fullChain = [$primaryModel, ...$this->fallbackModels];

        if ($this->paidFallbackModel === '' || ! $this->queueDepthService instanceof QueueDepthServiceInterface) {
            return $fullChain;
        }

        $queueDepth = $this->queueDepthService->getEnrichQueueDepth();

        if ($queueDepth >= $this->queueSkipFreeThreshold) {
            $this->logger->info('Queue depth {depth} >= {threshold}, skipping free models — using paid model directly', [
                'depth' => $queueDepth,
                'threshold' => $this->queueSkipFreeThreshold,
            ]);

            return [$this->paidFallbackModel];
        }

        if ($queueDepth >= $this->queueAccelerateThreshold) {
            $this->logger->info('Queue depth {depth} >= {threshold}, accelerating — primary free then paid', [
                'depth' => $queueDepth,
                'threshold' => $this->queueAccelerateThreshold,
            ]);

            return [$primaryModel, $this->paidFallbackModel];
        }

        return $fullChain;
    }
}
