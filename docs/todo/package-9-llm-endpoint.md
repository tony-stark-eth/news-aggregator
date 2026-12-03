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

- `AI_BASE_URL` (default: OpenRouter), an optional `AI_API_KEY` (falls back to `OPENROUTER_API_KEY`), and model
  names for enrichment, chat and embeddings, all set in the environment.
- With a base URL and no key, `AiAvailabilityInterface` counts AI as available, and the settings page shows the
  endpoint.
- The failover chain uses the configured models only. The OpenRouter free list stays the default.
- Tests run against a fake OpenAI-compatible server (no real model needed).

## Step 4: embeddings on the own endpoint

- The `article.embedding` column is `vector(2048)`. A model with another dimension is refused with a clear error
  (checked on the first answer) instead of failing on every insert.
- README section "Own model": an Ollama example, models that fit 2048 dimensions or the steps to change the
  column, and the limits.

## Open questions (no owner decision needed now)

- Whether `DISPLAY_LANGUAGES` translations should use a smaller model on the own endpoint; measured in step 2.
