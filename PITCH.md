# News Aggregator

## What It Is

A self-hosted RSS/Atom aggregator that uses free AI models to categorize, summarize, extract keywords, translate, and score every article automatically. It runs on a single Docker host with zero external dependencies beyond an optional OpenRouter API key. Without AI, the system falls back to rule-based enrichment and keeps working.

## Key Features

**Feed Management**
- 16+ preconfigured sources across 5 categories (Politics, Business, Tech, Science, Sports)
- Add any RSS/Atom feed with configurable fetch intervals and reliability weights
- Source health monitoring with automatic disable on persistent failures
- OPML import and export for bulk source management with duplicate detection

**AI Enrichment (Three-Phase Pipeline)**
- Phase 1 (sync): rule-based categorization, summarization, keyword extraction, scoring -- articles appear instantly
- Phase 1.5 (async): full-text article fetch via Readability with per-domain rate limiting; switches itself off for a source after 10 failed fetches in a row (paywall, bot protection)
- Phase 2 (async): AI enrichment via OpenRouter free models -- articles upgrade in-place when complete
- Keyword quality filter removes noise tokens, keeps named entities (people, orgs, places)
- Sentiment scoring (-1.0 to +1.0) extracted in the same AI call at zero extra cost; rule-based keyword fallback
- Multi-language translation to all configured display languages (EN/DE/FR) with originals preserved

**Chat Assistant**
- Ask questions over the article archive (RAG with pgvector embeddings plus keyword search)
- Answers cite the articles they use; conversations keep their history across turns
- Embeddings are backfilled in the background below the free model's rate limit

**Smart Alerts**
- Keyword-based rules (instant, free, no AI)
- AI-powered severity evaluation with custom context prompts ("I hold Tesla stock, alert on EV policy changes")
- Hybrid mode: keyword match first, AI confirms only on hits -- cuts API calls by ~90%
- Transport-agnostic notifications (Pushover, Telegram, Slack, Discord, email)
- Per-rule cooldown, urgency levels, category filters
- YAML fixture files for version-controlled alert strategies

**Periodic Digests**
- Configurable daily/weekly AI-generated editorial summaries
- Category filters, article limits, cron scheduling
- On-demand generation via "Run Now" button
- Rule-based fallback produces structured article lists without AI

**Scoring & Ranking**
- Category weight, recency decay, source reliability, multi-source coverage bonus
- AI confidence boost for enriched articles
- Sentiment slider (-10 to +10) in navbar re-ranks articles by mood; extreme values filter opposite sentiment
- Chat assistant tone adapts based on slider position (hopeful at +4+, critical at -4-)
- Score explanation tooltip on every article
- Periodic rescoring keeps rankings fresh

**Article Management**
- Bookmarks -- save for later, persist per-user, filter dashboard
- Per-user read state tracking
- Content fingerprint deduplication across sources (URL, title similarity, content hash)
- Configurable data retention with automatic cleanup

**Real-time Updates**
- Mercure SSE push via built-in FrankenPHP/Caddy hub -- zero additional infrastructure
- New articles banner appears while reading
- Article cards update in-place when AI enrichment completes
- htmx for declarative partial page updates, no-reload filtering, inline actions

**Search**
- Full-text search via SEAL + Loupe (SQLite-based, zero infrastructure)
- Covers title, content, summary, source name, category, and extracted keywords
- Inline dashboard filter for instant client-side search-as-you-type
- Auto-reindex on article creation, daily full reindex as safety net

**Operations**
- Health check endpoint (`/health`) for container orchestration, no auth required
- Settings UI for runtime configuration without container restart
- Dynamic paid model routing -- automatic acceleration when enrichment queue is deep
- AI model quality tracking with circuit breaker (3 failures = 24h fallback)
- Blocked model list via environment variable

## How It Compares

Checked on 2026-12-01; details, sources and the claims that could not be confirmed are in [`docs/research/competitor-analysis-2026-12.md`](docs/research/competitor-analysis-2026-12.md). "n/c" means not checked.

| | Miniflux | FreshRSS | NewsBlur | Oksskolten | Inoreader | Feedly | **News Aggregator** |
|---|---|---|---|---|---|---|---|
| Self-hosted | Yes | Yes | Yes, heavy stack (PostgreSQL, MongoDB, Redis, Celery) | Yes, one container | No | No | **Yes, six containers incl. PostgreSQL** |
| AI summaries | Add-on (miniflux-ai) | Third-party extensions | Ask AI, Daily Briefing (Premium Archive) | Yes | Yes (Pro) | Pro+ | **Yes, free models** |
| Translation | No | No | n/c | Yes | Yes | n/c | **Yes, every display language** |
| Rule-based fallback for every AI feature | – | – | No | No | No | No | **Yes** |
| Own or local LLM endpoint | – | Via extension | Yes (self-hosted) | No (cloud providers) | Own API key | No | **Yes, any OpenAI-compatible endpoint (`AI_BASE_URL`)** |
| Deduplication | Requested (#797) | Requested (#948) | Story clustering | n/c | Duplicate filters (unconfirmed) | Pro+ | **URL, title, fingerprint; no cluster view** |
| Mute and filter rules | Regex include/exclude filters | Yes | n/c | n/c | Filters (Pro) | Mute filters (Pro+) | **Keyword, source or category, per user; undo from the card** |
| Alerts with a context prompt | No | No | No | No | Rules | AI Feeds (Pro+) | **Keyword first, AI confirms** |
| Sentiment control | No | No | No | No | No | No | **Slider, AI + rule-based** |
| Briefing or digest | No | No | Daily Briefing | n/c | Email digests | n/c | **Configurable AI digests** |
| Outgoing feeds | Add-on (miniflux-ai) | User queries as RSS | Tag feeds | n/c | Output feeds (Pro) | n/c | **Atom and JSON Feed of articles, a category, bookmarks; Atom of alert matches and digests; per-user tokens** |
| MCP server | No | No | Yes | Yes | n/c | n/c | **Yes: search, latest, full text, bookmarks, read marks, alert rules and matches, digests; per-user tokens, setup shown on `/api-tokens`** |
| Client sync API (Fever, Google Reader) | Yes | Yes | Own apps | n/c | API | n/c | **Yes: Fever and Google Reader, read state and bookmarks both ways, AI summary in each item** |
| Real-time UI updates | No | No (WebSub for ingestion) | n/c | n/c | n/c | n/c | **Mercure SSE** |
| Cost | Free | Free | Free self-hosted; $36–99/yr hosted | Free | €6.67/mo | about $7–13/mo | **Free** |

**Still unique here:** enrichment that always runs, with a rule-based fallback for every AI feature, so the system works without an API key; alerts that check keywords first and let AI judge the hits against a context prompt; the sentiment slider; explainable scoring; and model failover with quality tracking. No other product found has a sentiment control or a rule-based fallback for every AI feature.

**No longer unique:** free AI enrichment in a self-hosted reader. At least eight open-source projects now ship AI summaries, translation or chat (Oksskolten, zenfeed, Glean, feeds.fun, MrRSS, Krss, self-hosted NewsBlur, FreshRSS extensions), and Readwise Reader, Inoreader and Feedly sell AI summaries.

**Where it lags:** mute rules without regular expressions or AI-judged rules, and an install heavier than the single-binary readers. Shipped since the comparison: an own or local OpenAI-compatible LLM endpoint, a PWA, keyboard navigation, mute rules, outgoing feeds, an MCP server for assistants and the Fever and Google Reader APIs for reader apps. The ranked list of what to build next is in section 4.3 of the analysis.

## Architecture

- **Domain-driven design** with 7 bounded contexts + Shared (Article, Enrichment, Source, Notification, Digest, Chat, User)
- **Interface-first** -- all service and repository boundaries defined by interfaces
- **Three-phase enrichment pipeline** -- articles appear instantly with rule-based data, upgrade in-place when AI completes
- **ModelFailoverPlatform** -- decorator chains free models with automatic fallback (openrouter/free -> minimax -> glm -> gpt-oss -> qwen -> nemotron)
- **Mercure SSE** -- real-time push via FrankenPHP/Caddy built-in hub, zero additional infrastructure
- **htmx** -- declarative partial page updates without a JavaScript framework
- **Symfony Messenger** -- async enrichment via Doctrine transport (no Redis required)
- **SEAL + Loupe** -- zero-infrastructure full-text search backed by SQLite

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Runtime | FrankenPHP + Caddy (automatic HTTPS, HTTP/3) |
| Framework | Symfony 8.2, PHP 8.5 |
| Database | PostgreSQL 17 + PgBouncer |
| Search | SEAL + Loupe (SQLite-based) |
| AI | Symfony AI Bundle + OpenRouter free models + ModelFailoverPlatform |
| Frontend | Twig + DaisyUI + htmx + TypeScript (Bun + AssetMapper) |
| Real-time | Mercure SSE (built into FrankenPHP/Caddy) |
| Async | Symfony Messenger (Doctrine transport) |
| Notifications | Symfony Notifier (Pushover, Telegram, Slack, Discord, email) |
| Monitoring | Ember (Caddy/FrankenPHP metrics TUI) |

## Quality Standards

- **PHPStan level max** with 10 extensions and two narrow `ignoreErrors` entries (checked exceptions in config closures, dynamic static calls)
- **Mutation testing** via Infection -- 80% MSI minimum, 90% covered code MSI
- **1,200+ test methods** across 147 test classes (unit, integration, functional, browser end-to-end)
- **Xdebug path coverage** for accurate branch coverage
- **PHPat architecture tests** enforcing bounded context boundaries
- **ECS + Rector** auto-enforcement of coding standards
- **Pre-commit hook** runs ECS + PHPStan; pre-push hook runs mutation testing when `src/` changed
- **CI pipeline** runs quality checks + tests on every PR in Docker (same containers as local dev) and smoke-tests the production image

## Status

In daily use on a home server. More than 180 merged PRs and 125 closed issues as of December 2026. Current work: the remaining gaps in "Where it lags", in the order of the analysis's shortlist.

## License

MIT
