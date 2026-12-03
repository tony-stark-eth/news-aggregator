# Package 9: own LLM endpoint

The product-owner agent picked this package on 2026-12-03 as the next one that needs no decision from the owner:
no money, no keys, no release and no device in hand. It is #1 on the shortlist in
`docs/research/competitor-analysis-2026-12.md`. The Hannes and Petra personas want enrichment, chat and
embeddings to run in the house, without an OpenRouter account. The failover fix comes first because the endpoint
work changes the same class.

One PR per step, CI green, then merge.

## Step 1: the failover keeps going after a 429 (part of #112)

Before this step, `ModelFailoverPlatform` ended the whole chain on any `RateLimitExceededException`, which also
skipped the paid fallback model. OpenRouter sends a 429 in two cases:

- **One model is limited.** A provider rate-limits a single model upstream ("Provider returned error",
  "temporarily rate-limited upstream"). Only that model is affected.
- **The account's free quota is used up.** The message names `free-models-per-min` or `free-models-per-day`.
  Every `:free` model and `openrouter/free` are affected, paid models are not.

Done:

- `ModelCooldownInterface` / `ModelCooldown` keeps a cooldown per key in `shared_state.cache` (DBAL). The
  enrichment worker, the web server (chat) and the digests therefore share it.
- **One model limited:** that model cools down for its `Retry-After` time, capped at one day, or 60 s without
  one. The chain goes on with the next model.
- **Free quota used up:** the key `openrouter:free-tier` cools down for 60 s (per minute) or 3600 s (per day,
  probed hourly). Every free model is skipped, and the paid fallback is still tried.
- A model that is cooling down is skipped without a request. When the whole chain is cooling down, the caller gets
  a `RateLimitExceededException` at once and falls back to the rule-based result.
- The chat's own failover chain (`ArticleChatService`) uses the same cooldowns.

## Step 2: throughput baseline (part of #112)

Done:

- `article.enriched_at` is set when the enrichment completes (`Article::completeEnrichment()`).
- The Pipeline Status page shows the last 24 hours: articles enriched, articles per hour, and the median and 90th
  percentile of the wait from the fetch to the end of the AI enrichment.
- Rule-based articles complete while they are fetched, so they count for throughput but not for the wait.
- The numbers are portable (DQL plus PHP), so the page also works in the standalone app on SQLite.

Moved to a later step: the duration of each AI call per model. Enrichment, chat and embeddings record quality in
seven places, and each one would have to pass a duration. That fits better with step 3, where the endpoint and its
models change anyway.

## Step 3: OpenAI-compatible endpoint

Done:

- `AiEndpoint` reads `AI_BASE_URL`, `AI_API_KEY`, `AI_MODELS` and `AI_EMBEDDING_MODEL`. Without a base URL everything
  stays on OpenRouter as before.
- On an own endpoint `AI_MODELS` is the failover chain. It replaces `openrouter/free`, the free list, model discovery
  (`ConfiguredModelDiscovery`) and the paid fallback. Only `AI_API_KEY` is sent; the OpenRouter key never goes to
  another host (deviation from the first plan, which let `AI_API_KEY` fall back to it).
- `AiPlatformFactory` builds `ai.platform.app` (generic OpenAI-compatible platform of symfony/ai) and the failover
  chain. Chat and streaming chat use it too.
- AI counts as available with a base URL and at least one model; the settings page shows the endpoint host and the
  models.
- Embeddings go to `<AI_BASE_URL>/v1/embeddings` with `AI_EMBEDDING_MODEL`; without it there are no embedding jobs.
- Tests run against a fake OpenAI-compatible server (`MockHttpClient` in `AiPlatformFactoryTest`).
- README section "Own model" (moved here from step 4).

Moved to step 5: the duration of each AI call per model.

## Step 4: embeddings on the own endpoint (done)

- The `article.embedding` column is `vector(2048)`. `EmbeddingService` refuses a vector of another size, the breaker
  pauses the model after five failures and now also keeps the size the model returned (`recordDimensionMismatch()`,
  no expiry, cleared by the next success). The pipeline page shows it in the Embedding Pipeline block.
- README "Embedding dimensions": change the column and `EmbeddingService::DIMENSIONS` together, reset
  `embedding_model` and `embedding_requested_at`, let the backfill re-embed.
- Not done: the size as an env variable with a command that alters the column. A Docker user cannot change the
  constant today; worth it only if someone runs a model with another size.

## Step 5: call durations per model (done)

- `ModelFailoverPlatform` times each call (`ModelCallRecorder`, table `model_call`, one row per call: model, duration,
  answered or not) and records the model that actually answered (OpenRouter resolves `openrouter/free`). `/stats/ai`
  shows calls, failures, median and 90th percentile per model over the last 24 hours; `app:cleanup` deletes rows
  older than the log retention.
- Not covered: chat (`ArticleChatService`, `StreamingChatService`) and embeddings call `ai.platform.app` or the
  HTTP client directly, not the failover chain. Chat streams, so its duration would be the time to the first token.

## Open questions (no owner decision needed now)

- Whether `DISPLAY_LANGUAGES` translations should use a smaller model on the own endpoint; measured in step 2.
