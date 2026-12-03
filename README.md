# News Aggregator

[![CI](https://github.com/tony-stark-eth/news-aggregator/actions/workflows/ci.yml/badge.svg)](https://github.com/tony-stark-eth/news-aggregator/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
[![PHP 8.5](https://img.shields.io/badge/PHP-8.5-blue.svg)](https://php.net)

Self-hosted, AI-enhanced RSS/Atom news aggregator built with Symfony 8 + FrankenPHP. Run it on your server with Docker, **or without any server as an app on Android and the desktop**: the whole application runs as PHP in WebAssembly with SQLite inside a [Tauri 2](https://tauri.app) app ([standalone app](#no-server-needed-the-standalone-app-preview)).

**Download the newest app:** [Android (APK)](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_arm64.apk) · [Windows](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_x64-setup.exe) ([MSI](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_x64_en-US.msi)) · [macOS (Apple silicon)](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_aarch64.dmg) · [Linux (AppImage)](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_amd64.AppImage) ([.deb](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_amd64.deb)) — no server needed, details [below](#no-server-needed-the-standalone-app-preview).

![News Aggregator: self-hosted, AI-enhanced RSS and Atom reader](docs/social-preview.png)

| ![Feed with the reader pane, light theme](docs/screenshots/readme-reader-light.png) | <img src="docs/screenshots/readme-mobile.png" alt="Feed on a phone with the bottom tab bar" width="220"> |
|---|---|
| Feed with tone and score chips, reader pane from 1280px (light theme) | Phone: bottom tab bar, dark theme |

| ![Pipeline status](docs/screenshots/readme-pipeline.png) | ![Feed discovery](docs/screenshots/feed-discovery-found.png) |
|---|---|
| Pipeline status per source | Feed discovery: paste a website, pick its feed |

| ![Keyboard shortcuts](docs/screenshots/shortcuts-dialog-dark.png) | ![Offline copy](docs/screenshots/pwa-offline-cached-page.png) |
|---|---|
| Keyboard shortcuts (`?`) | Installable app: read pages stay available offline |

## No server needed: the standalone app (preview)

No web server, no Docker, no database to set up: the standalone app carries the complete News Aggregator. PHP 8.5 is compiled to WebAssembly and runs inside the app with SQLite; the app fetches your feeds itself, keeps articles, search index, bookmarks and your sign-in on the device, and works offline with what it has fetched.

| <img src="docs/screenshots/standalone-android-arm64-fetch.png" alt="Standalone app on Android, feed fetched on the phone" width="220"> | ![Standalone app on Linux, no server running](docs/screenshots/standalone-tauri-dashboard.png) |
|---|---|
| Android (arm64): fetched on the phone, no server | Linux desktop app, no server |

**Download** the newest build below (the links always point at the latest [`app-v*` release](https://github.com/tony-stark-eth/news-aggregator/releases?q=app-v&expanded=true), copied to the fixed release `app-updates` under names without the version) and sign in with `demo@localhost` / `standalone-demo`:

| Platform | File | Notes |
|---|---|---|
| Android (arm64) | [APK](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_arm64.apk), about 50 MB | Allow installs from your browser or file manager. [Obtainium](https://github.com/ImranR98/Obtainium) can watch this repository's `app-v*` releases and install updates. |
| Windows (x64) | [Setup (.exe)](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_x64-setup.exe) or [MSI](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_x64_en-US.msi), about 45 MB | Not signed for Windows: SmartScreen shows "Windows protected your PC", click **More info** → **Run anyway**. |
| macOS (Apple silicon) | [DMG](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_aarch64.dmg), about 38 MB | Not signed for macOS: the first time, right-click the app → **Open** → **Open** (or `xattr -dr com.apple.quarantine "/Applications/News Aggregator Standalone.app"`). |
| Linux (x86_64) | [AppImage](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_amd64.AppImage) (updates itself) or [.deb](https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/News-Aggregator-Standalone_amd64.deb) | `chmod +x` the AppImage and start it; the `.deb` installs with `sudo apt install ./…deb`. |

- **Updates:** the desktop app checks on start for a newer release and asks before it installs it ([dialog](docs/screenshots/standalone-update-dialog.png)). Releases and updates are signed (updater key, Android release key), so an update installs only if it comes from this project. The Linux `.deb` updates with the next `.deb`.
- **Preview:** enrichment is rule-based only (the app has no setting for an AI key yet), and alert matches only go to the notification log (no push). The earlier [debug-signed APK](https://github.com/tony-stark-eth/news-aggregator/releases/tag/apk-preview-2026-12-03) cannot update to a release: uninstall it first. Building from source: [Desktop app](#desktop-app-experimental); measurements and limits: [`docs/desktop.md`](docs/desktop.md).

Want AI summaries, chat and alerts around the clock, for several devices? Run the server version below; the apps and the browser then share one account.

## Features

- **Standalone app without a server (preview)** — the whole aggregator as PHP in WebAssembly with SQLite in a Tauri 2 app for Android and the desktop; fetches feeds on the device, works offline; the desktop app updates itself from signed releases
- **RSS/Atom feed aggregation** from configurable sources
- **AI-powered categorization & summarization** via OpenRouter free models (with rule-based fallback)
- **Keyword extraction** — AI-extracted entities (people, orgs, places) displayed as tags, searchable
- **Keyword quality filter** — removes noise tokens, keeps named entities
- **Multi-language translation** — translates articles to all configured display languages (EN/DE/FR) with client-side language selector; originals preserved
- **Smart alerts** with keyword and AI-based evaluation
- **Alert rule fixtures** — define alert strategies in YAML files, load via CLI
- **Periodic digests** with AI-generated editorial summaries; schedule presets with a plain-language preview
- **Chat assistant (Ask)** — ask questions about your articles; the answer cites the articles it found with hybrid semantic (pgvector) and keyword search, streams while it works and shows formatted text (lists, emphasis, links); conversations stay in a history that reopens with their sources
- **Full-text search** via SEAL + Loupe (zero infrastructure, SQLite-based) with auto-reindexing
- **Inline article filter** — client-side search-as-you-type on the dashboard
- **Sentiment scoring** — AI-extracted sentiment (-1.0 to +1.0) at zero extra cost, with rule-based keyword fallback
- **Mood control** — labelled range (-10 to +10) in the feed toolbar re-ranks articles by tone; extreme values filter the opposite tone; chat tone adapts
- **Reader** — article cards with tone and score chips; full text in a reader pane next to the feed from 1280px (inline below), keys `j` / `k` / `o` / `Esc`
- **Keyboard shortcuts** — `?` lists them all; `/` search, `g` then `f` / `u` / `s` / `a` / `o` / `p` for Feed, Unread, Saved, Ask, Sources, Pipeline; `b` bookmarks, `v` opens the original and `s` the story of the current article
- **Article scoring & ranking** based on recency, source reliability, and category weights
- **Score explanation tooltip** — hover to see scoring breakdown
- **Article bookmarks** — save for later, persist per-user, filter dashboard
- **Mute rules** — hide articles by keyword, source or category from feed, search and unread counts; mute a source or category from the article card (with Undo) and see what your rules hid in the last 7 days
- **Outgoing feeds** — read your enriched articles (summary, keywords, score and tone) as Atom from any feed reader or as a JSON Feed from a dashboard, all articles, one category or your bookmarks, plus your alert matches and digests as Atom, with a per-user read-only API token; **Subscribe** in the feed toolbar and on the alert and digest pages hands out the URLs of the view you are looking at
- **Assistants (MCP)** — an MCP server at `/mcp` lets Claude Code, Claude Desktop or any other MCP client search your articles, list the latest ones (by category, unread or bookmarked), read one in full, bookmark or mark articles read, list or create your alert rules, see what your alerts caught and read the newest digest, with the same API token and mute rules as the feeds; **Connect an assistant** on `/api-tokens` shows the setup for Claude Code and Claude Desktop with a new token
- **Reader apps (Fever and Google Reader API)** — read and sync in Reeder, Unread, Fiery Feeds, ReadKit or Read You (Fever) or in NetNewsWire, Capy Reader, FeedMe or NewsFlash (Google Reader API at `/greader`): sources and categories, with read state and bookmarks synced both ways (mark read, unread and starred in the app), the AI summary on top of each article and your mute rules applied; **Reader apps** on `/api-tokens` shows both server URLs, user name and password
- **Story clusters** — articles of different sources about the same event become one story: the feed shows one card with an "N sources" badge, unread counts and digests count stories; the story page compares the coverage (timeline, tone spread, wire copy, what each source stresses) and reading one article marks the story read, all without AI
- **Deduplication** of reposts (URL, and within a source title similarity and content fingerprint); the same item from another source is kept and joins its story
- **Feed discovery** — paste the address of a website into the source form; "Check feed" lists the RSS and Atom feeds it links to (or finds at common addresses such as `/feed`)
- **OPML import and export** — bulk source management with duplicate detection
- **Full-text article fetch (Readability)** — Phase 1.5 pipeline with per-domain rate limiting and per-source toggle
- **Real-time updates via Mercure SSE** — new articles banner, in-place enrichment updates, alert matches as system notifications
- **Installable app (PWA)** — install from the browser, shortcuts to Unread, Saved, Ask and Search; pages and articles read before stay readable when the server cannot be reached
- **htmx** — declarative partial page updates, no-reload filtering, inline actions
- **Mobile layout** — bottom tab bar, tables as cards, 44px touch targets; light and dark theme following the system
- **Desktop shell for a server (experimental)** — a Tauri 2 window for your server with native alert notifications
- **Health check endpoint** (`/health`) — container orchestration, no auth required
- **Settings UI** — sections for account (theme, reading language), reading, AI & privacy (models in use, what is sent to OpenRouter), notifications and system; runtime configuration of display languages, fetch interval, retention periods
- **Model failover** — free OpenRouter models in a chain; a rate-limited model pauses instead of ending the chain; an optional paid model takes over when the enrichment queue is deep
- **Own model endpoint** — run enrichment, chat, alerts and digests on Ollama, LM Studio, vLLM or any other OpenAI-compatible server instead of OpenRouter
- **AI statistics** — `/stats/ai` shows quality and call durations (median, 90th percentile) per model; the pipeline page shows how long articles wait for enrichment
- **Pipeline status** — one light and one sentence per pipeline (feeds, full text, enrichment, embeddings, sentiment), status chips in the top bar
- **Data retention** with configurable cleanup intervals
- **Scheduled maintenance** — daily cleanup + search reindex, embedding and sentiment backfills as a trickle, via Symfony Scheduler, with schedule state that survives worker restarts
- Single-user auth, multi-user ready architecture

## Tech Stack

- **Backend**: Symfony 8.2, PHP 8.5, Doctrine ORM
- **Server**: FrankenPHP 1.14 + Caddy (automatic HTTPS, HTTP/3)
- **Database**: PostgreSQL 17 + PgBouncer (connection pooling)
- **Frontend**: Twig + Tailwind CSS/daisyUI (built locally, no CDN; light and dark theme following the system setting, IBM Plex fonts self-hosted, grouped sidebar with pipeline status chips in the top bar; on phones a bottom tab bar and tables shown as cards; article reader pane from 1280px) + plain TypeScript (via Bun + AssetMapper)
- **AI**: Symfony AI Bundle + OpenRouter (free models, ModelFailoverPlatform)
- **Search**: SEAL + Loupe (SQLite-based, swap to Meilisearch later)
- **Async**: Symfony Messenger (Doctrine transport)
- **Monitoring**: Ember (Caddy/FrankenPHP metrics TUI)

## Requirements

- Docker & Docker Compose v2
- (Optional) OpenRouter API key for AI features

## Quick Start

No server at hand? Install the [standalone app](#no-server-needed-the-standalone-app-preview) instead.

### Option A: Run the published image

```bash
mkdir news-aggregator && cd news-aggregator

# Compose files and the settings template
curl -O https://raw.githubusercontent.com/tony-stark-eth/news-aggregator/main/compose.yaml
curl -O https://raw.githubusercontent.com/tony-stark-eth/news-aggregator/main/compose.prod.yaml
curl -o .env.local https://raw.githubusercontent.com/tony-stark-eth/news-aggregator/main/.env.example

# Edit .env.local:
#   APP_SECRET and CADDY_MERCURE_JWT_SECRET   two random values, e.g. from "openssl rand -hex 32"
#   APP_IMAGE=ghcr.io/tony-stark-eth/news-aggregator:latest   (uncomment the line; amd64 and arm64)
#   POSTGRES_PASSWORD and optionally OPENROUTER_API_KEY
#   ADMIN_EMAIL: the account you sign in with

# Tell Compose which files to use (or pass them with -f and --env-file on every call)
export COMPOSE_FILE=compose.yaml:compose.prod.yaml COMPOSE_ENV_FILES=.env.local

docker compose pull
docker compose up -d --wait --no-build

# First start only: create your account (asks for a password, at least 12 characters),
# then optionally load the demo categories, sources and digests; their first fetch starts at once
docker compose exec php php bin/console app:create-admin
docker compose exec php php bin/console app:seed-data

# Access at https://localhost:8443 (accept the self-signed certificate)
```

`.env.local` is used twice: Compose reads it for ports, database credentials and secrets, and every application container receives it as its environment. Change a value, then run `docker compose up -d` again. The stack refuses to start without `APP_SECRET` and `CADDY_MERCURE_JWT_SECRET`.

The same stack built from a checkout: `make prod-build`, then the commands above without `APP_IMAGE` and `docker compose pull`. `make prod-smoke` builds the image, starts it in a Compose project of its own, checks health, assets, login, the Mercure hub and the workers, and removes it again — CI runs the same test on every pull request.

### Option B: Development stack from source

```bash
git clone https://github.com/tony-stark-eth/news-aggregator.git
cd news-aggregator
cp .env.example .env.local
# Edit .env.local
make start
make sf c="app:seed-data --with-demo-user"   # first start only: demo data and the account demo@localhost / demo

# Access at https://localhost:8443
# (Accept the self-signed certificate on first visit)
```

## Configuration

Copy `.env.example` to `.env.local` and adjust:

| Variable | Description | Example |
|----------|-------------|---------|
| `ADMIN_EMAIL` | Default account of `app:create-admin` | `admin@example.com` |
| `OPENROUTER_API_KEY` | OpenRouter API key (optional) | `sk-or-...` |
| `OPENROUTER_PAID_FALLBACK_MODEL` | Paid model added to end of failover chain | `google/gemini-2.5-flash-lite` |
| `OPENROUTER_BLOCKED_MODELS` | Comma-separated blocked model IDs | (empty) |
| `OPENROUTER_EMBEDDING_MODEL` | Embedding model for semantic search (must return 2048 dimensions; changing it requires `app:embed-articles`) | `nvidia/nemotron-3.5-embed-1b:free` |
| `AI_BASE_URL` | Own OpenAI-compatible endpoint instead of OpenRouter (see [Own model](#own-model)) | `http://ollama:11434` |
| `AI_API_KEY` | Key of the own endpoint, if it needs one (the OpenRouter key is never sent there) | (empty) |
| `AI_MODELS` | Comma-separated chat models of the own endpoint, the first one is tried first | `qwen3:8b,llama3.2` |
| `AI_EMBEDDING_MODEL` | Embedding model of the own endpoint (2048 dimensions); empty: keyword search only | (empty) |
| `NOTIFIER_CHATTER_DSN` | Notification transport DSN | see below |
| `FETCH_DEFAULT_INTERVAL_MINUTES` | How often to fetch feeds | `60` |
| `DISPLAY_LANGUAGES` | Comma-separated display languages | `en` |
| `MERCURE_URL` | Internal Mercure hub URL (for publishing) | `http://php/.well-known/mercure` |
| `MERCURE_PUBLIC_URL` | Hub URL for browser SSE; a path is resolved against the page origin | `/.well-known/mercure` |
| `MERCURE_JWT_SECRET` | JWT secret for Mercure publishing | `!ChangeThisMercureHubJWTSecretKey!` |
| `QUEUE_ACCELERATE_THRESHOLD` | Queue depth to start using paid model | `20` |
| `QUEUE_SKIP_FREE_THRESHOLD` | Queue depth to skip free models entirely | `50` |
| `FULL_TEXT_FETCH_ENABLED` | Enable full-text article fetching | `true` |
| `FULL_TEXT_FETCH_TIMEOUT` | HTTP timeout for full-text fetch (seconds) | `15` |
| `FULL_TEXT_RATE_LIMIT_REQUESTS` | Max requests per domain in rate limit window | `2` |
| `FULL_TEXT_RATE_LIMIT_INTERVAL` | Rate limit sliding window (seconds) | `5` |
| `RETENTION_ARTICLES` | Article retention period | `90` |
| `RETENTION_LOGS` | Notification/digest log retention | `30` |
| `COVERAGE_DAILY_LIMIT` | AI coverage comparisons of stories per day (Settings page) | `40` |
| `SEARCH_REINDEX_DAILY` | Daily full search reindex (maintenance schedule) | `true` |

### Accounts

`app:create-admin [email]` creates an account. It asks for the password twice; in scripts, pass `--password-stdin` and write the password to standard input. A forgotten password is replaced with `--reset-password`:

```bash
docker compose exec php php bin/console app:create-admin --reset-password
```

`app:seed-data --with-demo-user` also creates `ADMIN_EMAIL` with the password `demo`, for development only: the production environment refuses it.

## Notification Setup

Notifications use Symfony Notifier. Install a transport package, then set the DSN.

### Popular transports

```bash
# Pushover (recommended for Android)
composer require symfony/pushover-notifier
# DSN: pushover://USER_KEY@TOKEN

# Telegram
composer require symfony/telegram-notifier
# DSN: telegram://BOT_TOKEN@default?channel=CHAT_ID

# Slack
composer require symfony/slack-notifier
# DSN: slack://TOKEN@default?channel=CHANNEL

# Discord
composer require symfony/discord-notifier
# DSN: discord://TOKEN@default?webhook_id=ID&webhook_token=TOKEN

# Email (via Mailer)
composer require symfony/mailer
# DSN: mailto://from@example.com?to=you@example.com
```

Set in `.env.local`:
```dotenv
NOTIFIER_CHATTER_DSN=pushover://USER_KEY@TOKEN
```

## Alert Rules

Alert rules watch incoming articles and send notifications when matched. All alert matches are logged to the notification log regardless of whether a notification transport is configured. The log shows delivery status: **sent** (green), **skipped** (gray, no transport), or **failed** (red).

### Loading from fixtures

Define alert strategies in YAML and load them via CLI:

```bash
make sf c="app:load-alert-rules fixtures/alert-rules/portfolio.yaml"
make sf c="app:load-alert-rules fixtures/alert-rules/"  # load all files in directory
make sf c="app:load-alert-rules fixtures/alert-rules/portfolio.yaml --dry-run"  # preview
make sf c="app:load-alert-rules fixtures/alert-rules/portfolio.yaml --purge"    # remove rules not in file
```

Fixture format (`fixtures/alert-rules/portfolio.yaml`):
```yaml
- name: "Hormuz De-escalation"
  type: ai
  keywords: ["hormuz ceasefire", "iran diplomacy", "iran peace deal"]
  context_prompt: "I hold CF Industries and K+S stocks that profit from the Hormuz blockade..."
  urgency: high
  severity_threshold: 6
  cooldown_minutes: 30
```

### Creating via UI

Navigate to **Alerts** in the sidebar. Each rule has a **type**:

| Type | Behavior |
|------|----------|
| `keyword` | Matches if any keyword appears in title/summary. Fast, no AI calls. |
| `ai` | Sends all articles to AI for evaluation against a context prompt. |
| `both` | Keyword match first, then AI confirms on keyword hits only (~10-20 AI calls/day). |

### Creating an alert rule

Navigate to **Alerts** in the sidebar, then **New rule**. The form has three sections:

1. **Rule**: a **name** (e.g. "AI funding news") and comma-separated **keywords**, e.g. `OpenAI, Anthropic, funding round`. An article matches when its title, summary or text contains one of them; a rule without keywords never matches.
2. **AI check**: notify on **every keyword match**, or only on **matches the AI rates as severe**. The AI rates each match from 1 to 10 against the **minimum severity**; **what matters to you** gives it context, e.g.:
   > "Alert me when there is news about AI startup funding rounds over $10M. Ignore incremental product updates."
3. **Delivery**: **urgency** (`low`, `medium`, `high`, shown in the subject) and the **quiet time** in minutes before the rule may send again.

Categories can be set per rule in the YAML fixtures (`app:load-alert-rules`).

![New alert rule](docs/screenshots/redesign-3c-after-alert-new.png)

## Digest Configuration

Digests are periodic AI-generated editorial summaries. Navigate to **Digests** to manage configurations.

![Digests page](docs/screenshots/digests.png)

| Setting | Description |
|---------|-------------|
| **Schedule** | A preset (every day 08:00, weekdays 07:00, Mondays 09:00, every 6 hours) or a cron expression; the form reads it back in plain language ("Weekdays at 07:00") with the next three runs, and the list shows the same sentence |
| **Categories** | Which categories to include (none ticked = all) |
| **Articles per digest** | How many of the highest-scored articles since the last digest (default: 10) |
| **Enabled** | Toggle digest on/off without deleting it |

Full CRUD: create, edit, and delete digest configurations from the UI. Use the **Run Now** button to trigger a digest on demand without waiting for the schedule. View past digest content and included articles from the history section.

The maintenance schedule runs `app:process-digests` every 5 minutes; it dispatches the digests whose schedule is due. Times are server time (UTC by default). An invalid cron expression is rejected when you save.

## AI Integration

AI features use [OpenRouter](https://openrouter.ai) free models via `symfony/ai-bundle`.

- **No API key required** — the system falls back to rule-based categorization/summarization.
- **Primary model**: `openrouter/free` — auto-routes to the best available free model.
- **Failover chain**: If `openrouter/free` is unavailable, `ModelFailoverPlatform` tries minimax, glm, gpt-oss, qwen, and nemotron in sequence. A model that a provider rate-limits is skipped for a minute (or the `Retry-After` time); when the account's free-model quota is used up, every free model is skipped (an hour for the daily quota) and the paid fallback model, if set, still answers.
- **Pipeline status**: the Pipeline Status page (`/settings/pipelines`) opens with one light and one sentence per pipeline (feeds, full text, AI enrichment, embeddings, sentiment); sections with a yellow or red light are open, the others open from their line.

  ![Status overview on the pipeline page](docs/screenshots/pipelines-status-first.png)
- **Throughput**: the Pipeline Status page (`/settings/pipelines`) shows the last 24 hours: articles enriched, articles per hour, and the median and 90th-percentile wait from the fetch to the end of the AI enrichment (`article.enriched_at`).
- **Quality gates**: AI responses are validated for structure and confidence (>= 0.7). Low-confidence results fall back to rule-based output.
- **Keyword-first alerts**: For `both`-type rules, AI is only invoked on keyword matches — typically 10-20 AI calls per day.
- **Blocked models**: Set `OPENROUTER_BLOCKED_MODELS=model-id-1,model-id-2` to permanently skip unreliable models.
- **Stats**: Run `make sf c="app:ai-stats"` to see model quality metrics.
- **Call durations**: **/stats/ai** lists every model of the failover chain with its calls, failures, and the median and 90th-percentile duration of the last 24 hours. `app:cleanup` deletes the records after the log retention.

![Call durations on /stats/ai](docs/screenshots/ai-stats-call-durations.png)


### Own model

Set `AI_BASE_URL` to run enrichment, chat, alerts and digests on your own OpenAI-compatible server (Ollama, LM Studio, vLLM, llama.cpp) instead of OpenRouter:

```dotenv
AI_BASE_URL=http://ollama:11434
AI_MODELS=qwen3:8b,llama3.2
# optional: AI_API_KEY=..., AI_EMBEDDING_MODEL=...
```

- The app calls `<AI_BASE_URL>/v1/chat/completions` (a trailing `/v1` in the URL is fine). `AI_MODELS` is the failover chain: the first model answers, the next ones take over on errors. Without a model the app stays rule-based.
- The OpenRouter key, the free-model list, model discovery and `OPENROUTER_PAID_FALLBACK_MODEL` are not used; only `AI_API_KEY` is sent, and only to the own endpoint.
- Embeddings use `AI_EMBEDDING_MODEL` at `<AI_BASE_URL>/v1/embeddings`. It must return 2048 dimensions (the `article.embedding` column, see [Embedding dimensions](#embedding-dimensions)); without it semantic search is off and the keyword search still works.
- **Settings → AI & privacy** shows the endpoint host and the models.

#### Embedding dimensions

The `article.embedding` column is `vector(2048)`, the size of the default OpenRouter model. A model that returns another size (768 for `nomic-embed-text`, 1024 for `mxbai-embed-large`) cannot store its vectors: the request counts as failed, the model is paused for 15 minutes after five failures, and **Pipelines → Embedding Pipeline** names the model and the size it returned. Chat and search still work with keywords.

To use such a model, change the column and the constant `EmbeddingService::DIMENSIONS` to the same size (this needs a build from source), then let the backfill embed every article again:

```sql
ALTER TABLE article ALTER COLUMN embedding TYPE vector(768) USING NULL;
UPDATE article SET embedding_model = NULL, embedding_requested_at = NULL;
```

Write it as a migration by hand (`doctrine:migrations:diff` does not know the `vector` type). The backfill (`app:embed-articles`, every two minutes) then queues all articles.

![Dimension warning on the pipeline page](docs/screenshots/pipelines-embedding-dimensions.png)

![Own endpoint on the settings page](docs/screenshots/settings-own-endpoint.png)

### AI enrichment pipeline

Each fetched article goes through this pipeline:

1. **Categorization** — assigns a category (politics, tech, business, science, sports)
2. **Summarization** — generates a 1-2 sentence summary
3. **Keyword extraction** — extracts 3-5 key entities (people, organizations, places, topics)
4. **Sentiment scoring** — extracts sentiment from -1.0 to +1.0 (zero extra cost, same API call)
5. **Translation** — translates title and summary if the source language differs from English

All four steps use the same decorator pattern: AI tries first, rule-based fallback on failure. Keywords and translations are stored alongside the original content.

### Source language & translation

Sources have a `language` field (e.g. `de`, `en`). When a source's language is not English, the AI translates the title and summary after enrichment. The original text is preserved (`titleOriginal`, `summaryOriginal`) and shown via a tooltip on the article card.

Add a language when creating a source in the UI, or set it in the seed data.

## Search

Articles are indexed via SEAL + Loupe (SQLite-based, zero infrastructure). Search covers title, content, summary, source name, category, and extracted keywords.

- **Search page** — full-text search via `/search?q=...` (top-bar field on every other page), category chips (`&category=tech`), result count (best 50) and suggestions when nothing matches
- **Inline filter** — type in the filter input above the dashboard article list for instant client-side filtering
- **Auto-reindex** — new articles are indexed automatically via a Doctrine event listener. A daily full reindex runs as a safety net via the maintenance scheduler.
- **One shared index** — the web container and all workers mount the `loupe_data` volume at `/app/var/loupe`, so an article is searchable as soon as a worker has stored it. Keep that mount on every service that runs application code if you write your own compose file.
- **Memory** — Loupe keeps its vocabulary in memory while indexing (about 100 MB for 16,000 full-text articles), so the workers run with `memory_limit=512M` and stop gracefully at 256 MB.
- **Reindex on start** — the web container brings the index up to date in the background when it starts. Unchanged articles are skipped, so this takes seconds unless the index is empty.
- **Manual reindex**: `make sf c="app:search-reindex"` (add `-v` for progress and memory per batch). Building an empty index needs memory in proportion to the vocabulary — about 250 MB and 7 minutes for 16,000 full-text articles — so raise the limit for that case: `docker compose exec php php -d memory_limit=512M bin/console app:search-reindex`

## Chat Assistant (Ask)

**/chat** (sidebar: Read → Chat; tab bar: Ask) answers questions about your articles: "What happened with chip exports this week?", "Compare how two sources report the election". The assistant (`symfony/ai-agent`) calls a search tool up to five times per question; the tool combines semantic search over the article embeddings (pgvector) with the keyword index, so it still finds articles when embeddings are off. The answer cites the articles it used, which appear as sources below it, and status lines ("Searching articles…") stream in over Mercure while it works. Answers are written in Markdown and shown formatted (paragraphs, lists, bold and italic, links that open in a new tab); raw HTML in an answer is shown as text and images become links. **History** reopens earlier conversations with their answers and sources; **New Conversation** starts over. The tone follows the [Mood](#mood-sentiment) setting. Chat runs on the same models as the enrichment, including an [own endpoint](#own-model); mute rules do not apply to it.

![Chat answer citing an article](docs/screenshots/readme-chat.png)

![A conversation reopened from History: formatted answer and its sources](docs/screenshots/chat-markdown-answer.png)

## Article Bookmarking

Save articles for later reading with a single click. Bookmarks are persisted per-user and survive article cleanup. The dashboard includes a bookmark filter to show only saved articles.

![Dashboard with bookmarks](docs/screenshots/dashboard-bookmarks.png)

## Mute Rules

`/mute-rules` (sidebar: Automate → Mute rules) hides articles you never want to see: a keyword (in the title or summary, any case, also inside words), a source or a category. Muted articles disappear from your feed, search results and unread counts; they are not deleted and still reach alerts, digests and chat. Each user has their own rules; unmute a rule to bring its articles back.

![Mute rules](docs/screenshots/mute-rules.png)

The `⋯` menu on an article card mutes its source or category in one step: the card and its siblings leave the feed at once, and a notice offers **Undo**.

![Muting from the article card](docs/screenshots/mute-from-card-toast.png)

Below the rules, **Hidden in the last 7 days** lists the latest 50 articles your rules hid, each with the rule that hid it, so a keyword that catches more than you meant shows up.

![Articles hidden by mute rules](docs/screenshots/mute-rules-hidden.png)

## Story Clusters

When several sources report the same event, the feed shows one card for the story instead of one per source, with an **N sources** badge. The same article from another source, such as wire copy, is kept and joins the story instead of being dropped as a duplicate; only a repost by the same source (same address, same text or almost the same headline) is dropped. When a new source joins a story while the feed is open, the badge counts up in place instead of announcing a new article. An alert rule fires once per story, and the chat assistant sees one article per story. The rules need no AI and no API key: two articles of different sources published within 48 hours belong together when they carry the same text (wire copy) or share enough title words and keywords, unless each headline names something the other does not ("Merz meets Macron in Paris" and "Merz meets Meloni in Rome" stay apart); a story stops taking new articles after seven days, and each new one must match the first, so a story does not grow into an ongoing topic. The card stands for the first article of the story that your filters show: when you mute the first source or have read its article, the next source's article takes its place. When another source joins a story within a day of its first report, the story moves up in the newest-first feed to that report's time, and the card says "new source" with the time. Unread counts and digests count stories; a source's own list and your bookmarks still show every article. `app:cluster-articles --since=7d` groups articles that were stored before; `app:cleanup` removes stories that retention left with one article.

The rules prefer a missed story to a wrong one. They compare words, so headlines in different languages or with very different wording stay apart. With an embedding model configured, the article vectors also group such coverage, across languages too, and take out articles the title rules put into a story by mistake.

The **N sources** badge opens the story page (on a wide screen in the reader pane next to the feed; key `s` on the current card). It lists the articles in the order they were reported, each with its source, the time since the first report ("first", "+40 min", "+2 h"), its tone, the headline in your display language with the original when it was translated, and the summary. "Same text as" marks wire copy, and "Stresses" shows the keywords no other article of the story has. The header names the sources, the first report, the last update and the spread of the tone (lowest, mean, highest). Articles your mute rules hide stay hidden; the page says how many. All of this works without AI.

Opening one article of a story (the reader, the headline or the original) marks every article of the story you can see as read, so the story does not come back under **Unread** with another source's card. Scrolling past a card marks only that card. **Mark story read** on the story page does the same for the whole story. Reader apps and assistants (Fever, Google Reader API, MCP) still mark single items.

With AI, stories with three or more sources also get a short comparison written in the background: an overview of what the reports agree on and where they differ, and for each article what it stresses and what it leaves out, marked "AI" (at most `COVERAGE_DAILY_LIMIT` a day, 40 by default; the rule-based view stays when the model fails).

![A story card with the N sources badge](docs/screenshots/story-cluster-badge.png)

![The story page: every source with time, tone, headline and what only it mentions](docs/screenshots/story-page.png)

![The AI comparison on the story page: overview, and what each source stresses and leaves out](docs/screenshots/story-ai-coverage.png)

## Outgoing Feeds and API Tokens

`/api-tokens` (sidebar: System → API tokens) issues read-only tokens. A token is shown once; only its SHA-256 hash is stored, and revoking it stops every reader that uses it. With a token, `GET /feeds/articles.json` returns your articles as a [JSON Feed 1.1](https://www.jsonfeed.org/version/1.1/), in the dashboard's order and with your mute rules applied. Each item carries the summary, the keywords as `tags` and an `_news_aggregator` object with source, category, score and sentiment. Feed readers get the same items as Atom 1.0 from `/feeds/articles.atom` (summary, category and keywords as `atom:category`, source, score and sentiment in the `na:` namespace). `/feeds/bookmarks.atom` and `/feeds/bookmarks.json` carry your bookmarks.

Two more Atom feeds follow your alerts and digests. `/feeds/alerts.atom` has one entry per match of your alert rules, titled "rule: article" and linking to the article, with the AI's explanation as the summary when the rule asked a model (rule, urgency, match type and severity in the `na:` namespace); every match is listed, whether or not a notifier delivered it. `/feeds/digests.atom` has one entry per generated digest with its full text as HTML, linking to the digest's page. Both take `?limit=`; mute rules do not apply to them, as everywhere in alerts and digests.

```bash
curl -H "Authorization: Bearer na_…" "https://news.example/feeds/articles.json?category=tech&limit=10"
# Feed readers that cannot send headers: https://news.example/feeds/articles.atom?access_token=na_…
```

`?category=<slug>` limits the feed to one category and `?limit=` takes 1 to 100 articles (default 30). A token only opens `/feeds/` and the MCP server (`/mcp`); it never signs in to the web interface.

![API tokens](docs/screenshots/api-tokens.png)

### Subscribe from the feed

**Subscribe** in the feed toolbar offers the view you are looking at: all articles, the selected category or, with **Bookmarked**, your bookmarks (the unread and source filters have no feed). **Create a token and show the URLs** issues a token named after the view ("Feed: Tech") and shows its Atom and JSON URLs once, ready to copy. Existing tokens cannot fill in a URL, because only their hash is stored; revoke unused ones on `/api-tokens`. The alert rules and digest pages have the same **Subscribe** button for their Atom feed.

| ![Subscribe menu](docs/screenshots/feed-subscribe.png) | <img src="docs/screenshots/feed-subscribe-mobile.png" alt="Subscribe menu on a phone" width="220"> |
|---|---|

![Subscribe to alert matches](docs/screenshots/alert-feed-subscribe.png)

### Dashboards: Glance

[Glance](https://github.com/glanceapp/glance) reads the Atom feed with its `rss` widget, or the JSON Feed with a `custom-api` widget that also shows source and category. Keep the token in an environment variable (`NEWS_AGGREGATOR_TOKEN`):

```yaml
- type: rss
  title: News
  style: detailed-list
  feeds:
    - url: https://news.example/feeds/articles.atom?category=tech
      title: Tech
      headers:
        Authorization: Bearer ${NEWS_AGGREGATOR_TOKEN}

- type: custom-api
  title: Top news
  cache: 15m
  url: https://news.example/feeds/articles.json?limit=10
  headers:
    Authorization: Bearer ${NEWS_AGGREGATOR_TOKEN}
  template: |
    <ul class="list list-gap-10 collapsible-container" data-collapse-after="5">
    {{ range .JSON.Array "items" }}
      <li>
        <a class="size-title-dynamic color-primary-if-not-visited" href="{{ .String "url" }}">{{ .String "title" }}</a>
        <ul class="list-horizontal-text">
          <li>{{ .String "_news_aggregator.source" }}</li>
          <li>{{ .String "_news_aggregator.category" }}</li>
        </ul>
      </li>
    {{ end }}
    </ul>
```

Homepage and other dashboards that read RSS or JSON work the same way: a feed URL with `?access_token=` or the `Authorization` header.

## Assistants (MCP)

`/mcp` is a [Model Context Protocol](https://modelcontextprotocol.io) server (streamable HTTP, `symfony/mcp-bundle`). An assistant connected to it answers "what did my feeds say about the strike this week?" from your articles and cites them. It signs in with an API token from `/api-tokens`, sent as `Authorization: Bearer` header, and sees what you see: your mute rules apply to its lists. Reading never marks an article read; only `mark_read` does. Writes only touch your own bookmarks, read marks and alert rules.

| Tool | What it returns |
|---|---|
| `search_articles` | `query`, optional `days` and `limit` (1–50): the best matches of the chat's hybrid search (meaning and keywords) |
| `latest_articles` | optional `category` (slug), `unreadOnly`, `bookmarkedOnly`, `limit` (1–50): the newest articles in the feed's order |
| `get_article` | `id`: one article with its text (the full text when fetched), whether you read or bookmarked it |
| `bookmark_article` | `id`, optional `bookmarked` (default true; false removes the bookmark): the new state and whether it changed |
| `mark_read` | `ids` (1–50): which were marked now, which were already read and which do not exist |
| `list_alert_rules` | your alert rules: id, name, enabled, type, keywords, categories, urgency, severity threshold, cooldown, context |
| `create_alert_rule` | `name`, `keywords`, optional `type` (`keyword`, or `both` for the AI severity check), `severityThreshold` (1–10), `contextPrompt`, `urgency`, `cooldownMinutes`: the new rule, checked like the form on `/alerts/new` |
| `recent_alert_matches` | optional `limit` (1–50): your newest alert matches with rule, delivery status, AI severity and explanation, and the article |
| `latest_digest` | optional `name`: your newest digest as Markdown, with when it was generated and a link to it in the app |

Articles come back as compact JSON: id, title, source, category, published, url, summary, keywords and sentiment (-1 to 1). A recorded session and more on connecting: [docs/mcp.md](docs/mcp.md).

The quickest way in: **API tokens** → **Connect an assistant** issues a token named "MCP" and shows, once, the command for Claude Code, the block for Claude Desktop and the URL and header for other clients, with the token filled in.

![Connect an assistant](docs/screenshots/mcp-connect-assistant.png)

By hand, with a token from **New token**: Claude Code:

```bash
claude mcp add --transport http news https://news.example/mcp --header "Authorization: Bearer na_…"
```

Claude Desktop reads local servers from `claude_desktop_config.json`; [`mcp-remote`](https://www.npmjs.com/package/mcp-remote) bridges to the HTTP server and keeps the token in an environment variable:

```json
{
  "mcpServers": {
    "news": {
      "command": "npx",
      "args": ["-y", "mcp-remote", "https://news.example/mcp", "--header", "Authorization:Bearer ${NEWS_TOKEN}"],
      "env": { "NEWS_TOKEN": "na_…" }
    }
  }
}
```

Other clients take the URL and the header the same way. The standalone app has no MCP server (it opens no network port).

## Reader apps (Fever and Google Reader API)

Keep the reader app you like and let the aggregator feed it. `/fever/` speaks the [Fever API](https://feedafever.com/api), which Reeder, Unread, Fiery Feeds, ReadKit and Read You support; `/greader` speaks the Google Reader API (the subset FreshRSS and Miniflux serve), which NetNewsWire, Capy Reader, FeedMe, NewsFlash and Read You support. On **API tokens** → **Reader apps**, **Create a token and show the sign-in** shows, once, what the app asks for: the server URL (Fever or Google Reader), your user name (the account's email, typed exactly as shown for Fever) and a new token as the password. Choose "Fever" as the account type for the Fever server, "FreshRSS" or "Google Reader API" for the `/greader` server. Setup per app and what syncs: [docs/reader-apps.md](docs/reader-apps.md).

![Reader apps on /api-tokens](docs/screenshots/greader-reader-apps.png)

What syncs:

- Categories are groups, sources are feeds, articles are items (newest first, 50 per call). Muted articles stay out, as in the feeds.
- Each item's text is the AI summary (when there is one) followed by the full text if it was fetched, otherwise the feed's content, cleaned like the app's reader view.
- Read and unread, saved and unsaved go both ways: saved is a bookmark here. "Mark all read" in the app marks the articles fetched before the app's last refresh, for one feed, one group or everything.
- Adding, renaming or removing feeds happens on `/sources`, not in the app. Favicons are not sent yet.

The Fever API is only answered with a key: a missing or wrong one gets `{"api_version":3,"auth":0}`. The Google Reader API signs in with `/greader/accounts/ClientLogin` (email and token) and then wants the header `Authorization: GoogleLogin auth=<token>`; without it every call gets `401 Unauthorized`. Its apps read subscriptions, folders (categories), unread counts, streams (all, unread, starred, per feed or folder, with continuation) and items with the same text as Fever. Marking read, unread and starred in these apps syncs back (`edit-tag`, `mark-all-as-read` for a feed, a folder or everything up to the time of the app's last refresh), just like in Fever apps; the change needs the action token of `/token` (a wrong or missing one gets `401` with `X-Reader-Google-Bad-Token: true`, on which the apps fetch a new one). Adding, renaming or removing feeds and folders from the app is not supported: manage sources on `/sources`. Revoke the token in the list to sign the app out.

## OPML Import & Export

Manage sources in bulk via standard OPML files. Import feeds from other readers (Miniflux, FreshRSS, Feedly exports): every outline with an `xmlUrl` becomes a source, a top-level folder becomes a category (created when missing), feeds outside a folder go to "Uncategorized", and feeds already added or listed twice are skipped. **Check file** is a dry run: it lists every feed with its category and result (new, already added, listed twice) and the categories it would create, and saves nothing. **Import** then adds the new feeds and queues their first fetch. Export your current sources as OPML to back up or migrate to another reader.

![OPML import check](docs/screenshots/redesign-3c-after-source-import-check.png)

Navigate to **Sources** and use the Import/Export buttons.

## Real-time Updates

New articles and enrichment completions are pushed to the browser in real time via Mercure SSE (Server-Sent Events), built into FrankenPHP/Caddy with zero additional infrastructure.

- **New articles banner** — appears when new articles arrive while you are reading
- **In-place enrichment** — article cards update live when AI enrichment completes (category, summary, keywords appear without page reload)
- **Alert notifications** — when one of your alert rules matches, the page shows a system notification ("Desktop notifications" in the account menu asks for the permission). It works while a tab, the installed PWA or the desktop app is open; matches are published per user (`/alerts/{id}`)

The browser connects via the native `EventSource` API. No WebSocket server or polling required. Hub, app and browser speak Mercure protocol 1.0.

The web container and all three workers publish to the hub at `MERCURE_URL` (plain HTTP inside the compose network) and sign with `MERCURE_JWT_SECRET`; both must be the same for every service (`CADDY_MERCURE_URL` and `CADDY_MERCURE_JWT_SECRET` set them for all at once). The browser subscribes on the page's own origin, so the hub works under any host name or port without further configuration.

## Install as an App (PWA)

The web app can be installed from the browser (Chrome, Edge, Safari "Add to Home Screen"); once the browser offers it, the account menu shows **Install app**. The installed app opens in its own window, and its icon has shortcuts to Unread, Saved, Ask and Search.

A service worker (`public/sw.js`) keeps the pages and articles you open, so they stay readable when the server cannot be reached, for example away from home without a VPN. A kept copy says so in a notice at the top; a page you never opened shows a "No connection" page instead. Logging out deletes the kept pages.

Browsers only run service workers on HTTPS with a certificate they trust (or on `http://localhost`). With Caddy's own local certificate, trust its root certificate on each device, or serve the app under a real certificate (for example through Tailscale). Without that, the app still works, only without offline copies.

### Desktop app (experimental)

`desktop/` holds a thin [Tauri 2](https://tauri.app) shell: a window with the system web view that asks once for the server address and then shows the server's own pages (**Server → Change server…**, Ctrl/Cmd+Shift+S, to switch). Alert notifications appear as native notifications, and links to other sites open in the system browser.

A second spike in `desktop/standalone/` runs the whole app without a server: PHP 8.5 compiled to WebAssembly with SQLite, rendered in the web view; the database, the search index and the session are kept in IndexedDB, so the data survives a restart; feeds are fetched through a small proxy in the Tauri app. A service worker answers the app's requests from PHP, so htmx, the fonts and full page loads work as on the server (`cd desktop/standalone && bun run bundle && bun run web:build && bun run web:serve`, then http://localhost:8791/web/). `desktop/standalone/tauri/` packs it as a Tauri app that runs on Linux without any server (a custom-scheme handler relays the requests, `tauri/run-xvfb.sh` checks it) and as an Android APK (`tauri/android.Dockerfile`, 58 MB for arm64; `tauri/android-emulator.sh` runs it in an emulator, about 0.5 GB of memory). `desktop/standalone/pglite/` shows the app on PostgreSQL in WebAssembly (PGlite with pgvector) instead of SQLite, so far in Node. Summary and recommendation: `docs/desktop.md`; plan and measurements: `docs/todo/package-8-tauri.md`.

<img src="docs/screenshots/standalone-bridge-bookmarked.png" width="420" alt="Dashboard with the Bookmarked filter, served by PHP in WebAssembly without a server"> The `.deb` is about 1.5 MB. It is a spike to compare with the PWA (epic #230), not a release; pull requests that touch `desktop/` build it for Linux, Windows and macOS (`.github/workflows/desktop.yml`, unsigned artifacts).

```bash
make desktop-build        # Linux .deb and AppImage in desktop/build/, built in Docker (no Rust needed)
desktop/run-xvfb.sh       # run it on a virtual display against the dev stack and take screenshots
```

The system web view checks certificates like a browser: with Caddy's local certificate, trust its root certificate in the operating system first (`docker compose exec php cat /data/caddy/pki/authorities/local/root.crt`).

<img src="docs/screenshots/desktop-start-page.png" width="420" alt="Desktop app: start page asking for the server address"> <img src="docs/screenshots/desktop-dashboard.png" width="420" alt="Desktop app showing the dashboard">

## Full-text Article Fetch

Articles are fetched in full text during Phase 1.5 of the enrichment pipeline using Mozilla Readability. This runs between feed parsing and AI enrichment, so the AI receives the complete article text rather than a truncated RSS snippet.

- **Per-source toggle** — enable or disable full-text fetch on each source
- **Automatic switch-off** — after 10 failed fetches in a row (paywall, bot protection), full text switches off for the source; the sources page shows "off (failing)", and ticking the box in the edit form again tries anew
- **Per-domain rate limiting** — configurable sliding window to respect publisher limits
- **Graceful fallback** — if full-text fetch fails, the original feed content is used; the full-text status chip in the top bar counts the failures of the last 24 hours

## Health Check

A lightweight endpoint at `/health` returns system status without requiring authentication. Useful for Docker health checks and container orchestration.

```bash
curl -k https://localhost:8443/health
# {"status":"ok","checks":{"database":"ok","messenger":"ok"}}
```

## Settings

Runtime configuration is available at **Settings** in the sidebar. Settings use a hybrid approach: environment variables set defaults, and the UI allows overriding them at runtime without restarting containers.

![Settings page](docs/screenshots/settings.png)

Configurable values include display languages, fetch interval, article retention period, and log retention period.

## Mood (sentiment)

Every article receives a sentiment score from -1.0 (negative) to +1.0 (positive) during AI enrichment -- extracted in the same API call at zero extra cost. Articles without AI enrichment use a rule-based fallback with ~30 positive/negative keyword lists (title weighted 2x, capped at +/-0.8).

The "Mood" menu in the feed toolbar controls how sentiment affects your reading experience; article cards show a clear tone as a chip ("Upbeat +0.6", "Tense −0.7"):

| Mood value | Behavior |
|-------------|----------|
| 0 (center) | No sentiment influence -- default ranking |
| +/-1 to +/-5 | Boost articles matching your preferred sentiment |
| +/-6 to +/-10 | Boost matching sentiment AND filter out opposite articles |

![Sentiment slider positive](docs/screenshots/sentiment-slider-positive.png)

The chat assistant also adapts its tone: hopeful and solution-focused at +4 and above, critical and risk-focused at -4 and below.

Existing articles are scored by the sentiment backfill on the maintenance schedule (see [Backfills](#backfills)); to score them all at once:
```bash
make sf c="app:backfill-sentiment --limit=0"
```

Monitor progress on the Pipeline Status page (`/settings/pipelines`).

## Data Retention

Old articles and logs are pruned by the `app:cleanup` command, which the maintenance schedule runs once a day.

| Variable | Default | Description |
|----------|---------|-------------|
| `RETENTION_ARTICLES` | `90` | Articles fetched longer ago than this are deleted, together with their read states and notification logs. Bookmarked articles are kept regardless of age |
| `RETENTION_LOGS` | `30` | Notification and digest logs older than this are deleted |

Both values can be changed on the Settings page (1 to 3650 days). Deleted articles are also removed from the search index.

> **Upgrading:** before this was fixed (#250) the cleanup never ran, so an existing installation holds every article it ever fetched. The first run, one day after the worker starts with this version, deletes everything older than the retention period. Raise the retention on the Settings page first if you want to keep those articles.

Run manually:
```bash
make sf c="app:cleanup"
```

## Scheduled Tasks

Two Symfony Scheduler schedules drive all recurring work. A schedule only runs while a worker consumes its transport; the `worker` service does that for both.

| Schedule | Transport | Tasks |
|----------|-----------|-------|
| `fetch` | `scheduler_fetch` | Every minute: queue a fetch for each enabled source whose interval (source, else category, else default) has passed |
| `maintenance` | `scheduler_maintenance` | Daily `app:cleanup`, then daily `app:search-reindex` (unless `SEARCH_REINDEX_DAILY=false`); every two minutes the sentiment backfill and, with `OPENROUTER_API_KEY`, the embedding backfill; every five minutes `app:process-digests` |

The fetch schedule reads the sources and intervals at each run, so new sources and changed intervals count from the next minute; a source created or imported in the UI is fetched at once. The schedules keep their state in PostgreSQL (table `cache_items`), so intervals keep counting across the hourly worker restarts, container rebuilds and `cache:clear`. After downtime each task runs once, not once per missed interval. Keep exactly one consumer per schedule if you write your own compose file.

```bash
make sf c="debug:scheduler"   # next run of every task
```

### Backfills

Articles without a vector of the configured embedding model, and articles without a sentiment score, are filled in by two backfills on the maintenance schedule:

| Command | Every two minutes | Notes |
|---------|-------------------|-------|
| `app:embed-articles --limit=10 --max-queue-depth=10` | up to 10 embedding jobs | skipped while the embedding model is paused after repeated failures; an article is queued again after an hour at the earliest |
| `app:backfill-sentiment --limit=100 --max-queue-depth=100` | up to 100 sentiment jobs | rule-based, so each article is queued once; one without sentiment words stays unscored |

Embedding and sentiment jobs travel on their own transport, `async_background`, which the enrichment worker consumes before `async_enrich` (the backfills keep it short, so it never holds up enrichment for long, and behind a busy enrichment queue it would never get a turn). They never count towards the enrichment queue depth, so a backfill does not push enrichment onto the paid model (`QUEUE_ACCELERATE_THRESHOLD`, `QUEUE_SKIP_FREE_THRESHOLD`). `--max-queue-depth` keeps the background queue short, so embeddings of new articles come first.

On the free embedding model a full re-embed is slow: about 300 articles an hour, so roughly two days for 17,000 articles, and it shares the free model's rate limit with new articles. A paid embedding model does the whole archive (about 2 million tokens) for a few cents, but it must return 2048 dimensions, or the `article.embedding` column has to change. Run a backfill by hand with a larger limit when you want it faster: `make sf c="app:embed-articles --limit=500"`. The Pipeline Status page shows both backlogs and the background queue.

## Architecture

Domain-driven design with bounded contexts. See [docs/architecture.md](docs/architecture.md) for the full diagram.

```
Article    → core articles, scoring, deduplication
Source     → feed management, fetching, health tracking
Enrichment → rule-based + AI categorization/summarization/sentiment
Notification → unified alert rules + Notifier dispatch
Digest     → periodic AI-generated editorial summaries
User       → authentication, per-user read state
Shared     → AI infra, search, categories, cleanup commands
```

See [docs/article-lifecycle.md](docs/article-lifecycle.md) for the article pipeline diagram.

## Development

```bash
make up              # Start containers
make down            # Stop containers
make sh              # Shell into PHP container
make quality         # Run all quality checks (ECS + PHPStan + Rector)
make test            # Run all tests
make test-unit       # Run unit tests
make test-integration # Run integration tests
make infection       # Run mutation testing
make coverage        # Generate coverage report
make hooks           # Install git hooks
make ts-build        # Compile TypeScript
make css-build       # Build the Tailwind + daisyUI stylesheet (assets/styles/tailwind.css)
```

Start the stack with `make up`: it passes `.env.local` to Compose (`docker compose --env-file .env.local`), so values that Compose itself needs (`SERVER_NAME`, `HTTP_PORT`, `HTTPS_PORT`, `POSTGRES_*`) take effect. Application settings such as `OPENROUTER_API_KEY` are read from `.env.local` by Symfony in every container, with or without that flag.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## Security

See [SECURITY.md](SECURITY.md) for the vulnerability disclosure policy.

## License

[MIT](LICENSE)
