# CLAUDE.md

## Project

News Aggregator — self-hosted, AI-enhanced RSS/Atom aggregator. Symfony 8.2 + FrankenPHP 1.14 (PHP 8.5) + PostgreSQL. The base image tag in the `Dockerfile` pins the FrankenPHP and the PHP minor version; `composer.json`, `phpstan.neon` and `rector.php` must name the same PHP version (`BaseImageTest`).

See `PITCH.md` for full project overview.

## Planning Archive

Initial development planning files (task plan, progress log, research findings) are archived in `docs/archive/`. These document the full build-out from Phase 1-13 and are kept for historical reference.

## Quick Start

```bash
make up          # Start containers
make quality     # Run all quality checks
make test        # Run all tests
make hooks       # Install git hooks
```

## All Make Targets

### Docker
| Target | Description |
|--------|-------------|
| `make build` | Build Docker images (no cache) |
| `make up` | Start containers (detached, wait for healthy) |
| `make down` | Stop and remove containers |
| `make start` | Build + start |
| `make restart` | Down + up |
| `make logs` | Follow all container logs |
| `make sh` | Shell into PHP container |
| `make worker-logs` | Follow Messenger worker logs |

### Symfony
| Target | Description |
|--------|-------------|
| `make sf c="<cmd>"` | Run any bin/console command |
| `make cc` | Clear Symfony cache |
| `make sf-migrate` | Run Doctrine migrations |

### Code Quality
| Target | Description |
|--------|-------------|
| `make quality` | Run all quality checks (ECS + PHPStan + Rector) |
| `make phpstan` | PHPStan static analysis (level max) |
| `make ecs` | ECS coding standards check |
| `make ecs-fix` | Fix ECS coding standards issues |
| `make rector` | Rector dry-run |
| `make rector-fix` | Apply Rector fixes |

### Testing
| Target | Description |
|--------|-------------|
| `make test` | Run all PHPUnit tests |
| `make test-unit` | Run unit tests only |
| `make test-integration` | Run integration tests only |
| `make infection` | Mutation testing (unit suite, 80/90% MSI) |
| `make coverage` | Generate HTML coverage report |

### TypeScript
| Target | Description |
|--------|-------------|
| `make ts-build` | Compile TypeScript via Bun |
| `make css-build` | Build the Tailwind + daisyUI stylesheet (`assets/styles/tailwind.css`, build output) |
| `make css-watch` | Rebuild the stylesheet on template/TS/PHP changes |
| `make assets` | `ts-build` + `css-build` |
| `make ts-watch` | Watch and compile TypeScript |

### Production image
| Target | Description |
|--------|-------------|
| `make prod-build` | Build the production image (`app-php-prod`) |
| `make prod-smoke` | Build it, start it in its own Compose project (ports 18180/18443) and smoke test it (`tests/smoke/production.sh`) |

`.github/workflows/publish.yml` builds the image for amd64 and arm64 on native runners, smoke tests each and, on a `v*` tag, pushes `:<tag>-<arch>` and joins them in `:<tag>` and `:latest`. Anything the `Dockerfile` downloads must pick the architecture (`dpkg --print-architecture`).

### Desktop shell (spike, package 8)
`desktop/` is a Tauri 2 shell (plan: `docs/todo/package-8-tauri.md`; findings and recommendation: `docs/desktop.md`): `ui/` is the bundled start page that stores the server URL in localStorage and navigates the window there; the server's pages run without Tauri capabilities. `make desktop-build` builds the Linux bundles in Docker (`desktop/Dockerfile`, no Rust on the host) and writes `Cargo.lock` next to them; copy it to `desktop/src-tauri/` after a dependency change. `desktop/run-xvfb.sh` runs the binary against the dev stack on a virtual display (it trusts Caddy's root CA inside the container) and writes `docs/screenshots/desktop-*.png`. `desktop/standalone/` runs the app without a server (php-wasm + SQLite): `web/main.ts` is the shell at `/web/` (PHP worker + app iframe), `web/worker.ts` queues all PHP requests (php-wasm answers a second one with 500 while the instance is busy), turns PHP's sockets into fetch() (`tcpOverFetch`, a CA generated per boot) with `/__proxy/<url>` as CORS proxy (Tauri scheme handler with reqwest, `scripts/serve.ts` in the browser) and consumes `scheduler_fetch`, the message queues and, last, `scheduler_maintenance` itself (one message per run, every 30 s and after each POST; the bundle sets `SEARCH_REINDEX_DAILY=false`); `web/persist.ts` keeps `var/data.db`, `var/loupe`, `var/sessions` and the worker's cookies in IndexedDB (saved after each request that changed them, restored on boot, discarded when the bundled database changes), `web/sw.ts` the request bridge served at `/sw.js`; it shadows `public/sw.js` on purpose and rebuilds `Origin`/`Sec-Fetch-Site` of unsafe requests from the initiating client or the referrer (a service worker never sees them; Symfony's stateless CSRF check needs them). `scripts/trim-icu.sh` cuts php-wasm's ICU data from 30 to 6 MB (icupkg in Docker: no collation, currency, unit, zone, language/region names, converters, locales other than en/de/fr; break rules, dictionaries and transliterators stay, Loupe needs them) and `scripts/build-web.ts` swaps it in when `build/icu/icudt74l.dat` exists; `scripts/icu-check.mjs` compares tokenizer, transliterator and search results with both data sets. `.github/workflows/standalone.yml` builds the bundle (`SEED_FETCH=0`) on PRs that touch the app or `desktop/standalone/`, runs `scripts/node-poc.mjs --memfs --intl --crawl` (login, dashboard, every page in php-wasm under Node; exits 1 on a server error) and `icu-check.mjs`, and builds the shell; on PRs that touch `desktop/standalone/` itself it also stages `tauri/dist` once (Asyncify + JSPI) and job `app` builds the Tauri app on ubuntu-22.04 (deb, AppImage), windows-latest (msi, NSIS, the only one that keeps JSPI) and macos-latest (dmg), starts it with `tauri/ci-smoke.sh` (Linux under Xvfb must reach the login page, Windows and macOS must keep running) and uploads the bundles as artifacts. A tag `app-v<x.y.z>` (never `v*`, that is the server image) makes a release: `scripts/set-app-version.mjs` sets the version, `src-tauri/tauri.release.conf.json` adds the updater files signed with the secret `TAURI_SIGNING_PRIVATE_KEY`, job `android` signs the arm64 APK (`android.Dockerfile` also outputs it unsigned) with `ANDROID_KEYSTORE` (PKCS12, alias `news-aggregator`), job `release` publishes a pre-release and uploads `latest.json` (`scripts/release-files.mjs`, generic `{os}-{arch}` keys plus `{os}-{arch}-{installer}`) and the installers without the version (`News-Aggregator-Standalone_arm64.apk`, `_x64-setup.exe`, `_x64_en-US.msi`, `_aarch64.dmg`, `_amd64.AppImage`, `_amd64.deb`; the README's download links point there) to the release `app-updates`; the desktop app checks it on start (`src-tauri/src/updates.rs`, `tauri-plugin-updater` + dialog, desktop only, `plugins.updater` with the public key in `tauri.conf.json`; Linux only as AppImage); `workflow_dispatch` with `sign=true` signs without publishing. Windows and macOS stay unsigned for the OS. Plan: `docs/todo/package-12-standalone-releases.md`. `desktop/standalone/tauri/` is the same shell as a Tauri app: `scripts/stage-tauri.sh` (runs `trim-icu.sh` when needed) fills `tauri/dist`, `tauri/Dockerfile` builds with plain cargo, `tauri/run-xvfb.sh` takes `docs/screenshots/standalone-tauri-*.png`; the `app` scheme handler relays requests to the shell (`php-request` event, `php_respond` command) and the shell follows redirects itself (web views do not for custom schemes). Android hands custom-scheme handlers no request body: the shell patches XHR, fetch and form posts of the app page to keep the body in a stash and send only its id (`x-standalone-body` header, `__standalone_body` query parameter). `tauri/android.Dockerfile` builds the APK (`stage-tauri.sh asyncify jspi` first; the Tauri CLI runs as a non-root user, because root on the host has no inotify instances left) and `tauri/android-emulator.sh` measures it in an emulator (login, feed fetch, restart; `APK=<path>` installs another build, e.g. an arm64-only one from `--build-arg TARGETS=aarch64`, which the x86_64 image runs through ARM translation; Rust logs go to logcat, tag `standalone`; on Android reqwest trusts the Mozilla roots, since the platform verifier needs JNI); `tauri/android/MainActivity.kt` replaces the generated activity and pads the web view by the system insets (the Android web view reports no `env(safe-area-inset-*)`). `desktop/standalone/pglite/` is the PGlite spike (seanmorris `php-wasm` with `pdo_pglite`, Node only): `PgliteDriver.php` is a DBAL driver for it (the stock one needs `Pdo\Pgsql`), and its JS wrapper turns int8 strings into numbers (wasm32). `web/worker-pglite.ts` runs it in the shell (`?db=pglite` or `STANDALONE_DB=pglite` at build/stage time; `tauri/run-xvfb.sh` with `PGLITE=1` measures two starts).

### Database
| Target | Description |
|--------|-------------|
| `make db-create` | Create database |
| `make db-drop` | Drop database |
| `make db-reset` | Drop + create + migrate |
| `make export-postgres` | Dump PostgreSQL to `backup/postgres_backup.sql` |
| `make import-postgres` | Restore from backup |

### Git
| Target | Description |
|--------|-------------|
| `make hooks` | Install git hooks from `.githooks/` |

## Domain Overview

```
src/
├── Article/         # Core: articles, scoring, deduplication, content fingerprinting
│   ├── Repository/  # ArticleRepositoryInterface + Doctrine implementation
│   ├── Mercure/     # MercurePublisherService (real + null impl), ArticleCreatedMercureSubscriber
│   ├── Message/     # EnrichArticleMessage, FetchFullTextMessage, RescoreArticlesMessage
│   ├── Service/     # ReadabilityExtractorService, ArticleContentFetcherService, DomainRateLimiterService
│   └── MessageHandler/ # FetchSourceHandler (Phase 1), FetchFullTextHandler (Phase 1.5), EnrichArticleHandler (Phase 2)
├── Enrichment/      # Rule-based + AI categorization/summarization/keywords/translation/sentiment (decorator pattern)
├── Source/          # Feed management, fetching (laminas-feed), health tracking
│   └── Repository/  # SourceRepositoryInterface + Doctrine implementation
├── Notification/    # Unified alert rules (keyword/AI/both) + Notifier dispatch
│   └── Repository/  # AlertRuleRepositoryInterface, NotificationLogRepositoryInterface
├── Digest/          # Periodic AI-generated editorial summaries
│   └── Repository/  # DigestConfigRepositoryInterface, DigestLogRepositoryInterface
├── Chat/            # Conversational RAG assistant (symfony/ai-agent + pgvector)
│   ├── Controller/  # ChatController, ChatHistoryController
│   ├── Service/     # ArticleChatService (agent orchestration), StreamingChatService, EmbeddingService, ArticleContextFormatter, ChatMarkdownRenderer (answers as safe HTML)
│   ├── Store/       # ConversationMessageStore (DBAL-backed multi-turn persistence)
│   ├── Tool/        # ArticleSearchTool (hybrid semantic + keyword search, #[AsTool])
│   └── ValueObject/ # ChatResponse, ChatSources (an answer's article ids in the assistant message metadata, read back by ChatHistoryController)
├── Mcp/             # MCP server for assistants (/mcp, symfony/mcp-bundle): McpArticle (compact JSON), McpCaller (token user), McpJson, Tool/ArticleTools (read), Tool/ArticleStateTools (bookmark, read), Tool/AlertRuleTools (alert rules), Tool/AlertMatchTools (alert matches), Tool/DigestTools (latest digest as Markdown)
├── User/            # Auth (symfony/security-bundle), per-user read state (UserArticleRead), bookmarks (UserArticleBookmark), mute rules (MuteRule), API tokens (ApiToken)
│   ├── Controller/  # ToggleBookmarkController, MarkAllReadController
│   └── Repository/  # UserRepositoryInterface, UserArticleReadRepositoryInterface, UserArticleBookmarkRepositoryInterface
└── Shared/
    ├── AI/          # ModelFailoverPlatform, ModelDiscoveryService, ModelQualityTracker
    ├── Search/      # SEAL + Loupe full-text search (zero infrastructure)
    ├── Entity/      # Category (shared lookup), Setting (key-value config overrides)
    ├── Repository/  # CategoryRepositoryInterface, SettingRepositoryInterface + Doctrine implementations
    ├── Service/     # SettingsService (hybrid env-var defaults + DB overrides), QueueDepthService
    ├── ValueObject/ # EnrichmentMethod (cross-domain)
    ├── Scheduler/   # MaintenanceScheduleProvider (daily cleanup + reindex, state in PostgreSQL)
    ├── Command/     # app:cleanup, app:search-reindex, app:check-sources, app:process-digests
    ├── Controller/  # DashboardController, HealthController, SettingsController
    └── Twig/        # Extensions, NavigationExtension
```

## AI Integration

- **Three-phase enrichment**: Phase 1 (sync in FetchSourceHandler) applies rule-based categorization, summarization, keywords, scoring. Phase 1.5 (async via `async_fulltext` transport) fetches full article content using Readability.php with per-domain rate limiting. Phase 2 (async via `async_enrich` transport) runs full AI enrichment + translation. Articles appear instantly with rule-based data, get full-text content, then upgrade in-place when AI completes. Full-text fetch failures never block the pipeline. After `Source::FULL_TEXT_FAILURE_LIMIT` (10) failures in a row, `FetchFullTextHandler` switches full text off for the source (`full_text_disabled_at`); switching it on again resets the streak. `ReadabilityExtractorService` turns custom elements (`<app-article>`) into `<div>`s before sanitizing, because the sanitizer drops unknown elements with their children (#273).
- **Mercure SSE**: Real-time push via built-in FrankenPHP/Caddy Mercure hub. `MercurePublisherService` publishes article creation and enrichment completion events. Frontend uses native `EventSource` API to update article cards in-place and show "new articles" banner. Protocol 1.0: subscribe with `match=` (not `topic=`), the token `iss` in `config/packages/mercure.php` must equal the `issuer` in `frankenphp/Caddyfile` (`MercureProtocolTest`). Alert matches go to `/alerts/{userId}` (`AlertMercurePublisher`, called by `NotificationDispatchService`); `assets/ts/alert-notifications.ts` reads the topic from `[data-alert-notifications]` in the account menu and shows Web Notifications, which the desktop shell bridges to native ones. Every worker must set `MERCURE_URL` and `MERCURE_JWT_SECRET` exactly like the `php` service (`ComposeMercureTest` enforces it; `HubPublishTest` publishes to the real hub).
- **Primary model**: `openrouter/free` — auto-routes to best available free model, zero maintenance
- **Fallback chain**: `ModelFailoverPlatform` (PlatformInterface decorator) chains free → minimax → glm → gpt-oss → qwen → nemotron → optional paid model. A 429 does not end the chain: `ModelCooldown` (pool `shared_state.cache`) skips a rate-limited model for 60 s or its `Retry-After`; OpenRouter's account quota (`free-models-per-min`/`-per-day` in the message, key `ModelFailoverPlatform::FREE_TIER`) skips every free model (`:free`, `openrouter/free`) but not the paid one
- **Queue-aware routing**: When enrichment queue is deep, `ModelFailoverPlatform` skips free models to accelerate processing (configurable thresholds via `QUEUE_ACCELERATE_THRESHOLD` / `QUEUE_SKIP_FREE_THRESHOLD`)
- **Paid fallback**: `OPENROUTER_PAID_FALLBACK_MODEL` env var appends a low-cost paid model (e.g. `google/gemini-2.5-flash-lite`) to the end of the failover chain. Empty by default — pure free tier unless configured.
- **Rule-based fallback**: Always active — AI is an enhancement layer, not a dependency. Without an API key (`AiAvailabilityInterface`) and without full text, `FetchSourceHandler` marks articles complete instead of queueing `EnrichArticleMessage`, no embedding jobs are queued (the maintenance schedule drops the embedding backfill) and digests use the rule-based summary without calling a model
- **Quality gates**: `AiQualityGateService` — structured output validation, confidence >= 0.7, summary length heuristic
- **Circuit breaker**: `ModelDiscoveryService` — 3 consecutive failures → 24h fallback to DB-persisted model list
- **Keyword extraction**: AI extracts 3-5 entities per article (people, orgs, places), displayed as tags
- **Translation**: Multi-language — translates articles to all configured display languages (`DISPLAY_LANGUAGES`); client-side language selector (EN/DE/FR)
- **Alert fixtures**: YAML-based alert rule definitions, loadable via `app:load-alert-rules`
- **Keyword-first**: Alert rules always run keyword matching first; AI evaluation only on keyword matches (~10-20 calls/day)
- **Auto-reindex**: Doctrine listener indexes articles on persist/update; daily full reindex via maintenance scheduler
- **Schedules**: `fetch` and `maintenance` are consumed by the `worker` service (`scheduler_fetch`, `scheduler_maintenance`). Both are stateful (`scheduler_state.cache` pool, DBAL adapter, table `cache_items`) because the workers restart hourly; a new `#[AsSchedule]` must be stateful and added to the worker command in both compose files (`ComposeScheduleTest` enforces the latter). `fetch` holds one message a minute (`DispatchDueSourcesMessage`); its handler queues the due sources through `SourceFetchDispatcherInterface`, which sets `Source::$fetchRequestedAt` so a queued source is not queued twice (#274). Queue source fetches through that service, not with a bare `FetchSourceMessage`
- **Background transport**: `GenerateEmbeddingMessage` and `ScoreSentimentMessage` travel on `async_background` (queue `background`), consumed by the enrichment worker before `async_enrich`; `QueueDepthService::getEnrichQueueDepth()` counts only `enrich`, so they never push enrichment onto the paid model. Every transport needs exactly one consumer in both compose files (`ComposeTransportTest`). The maintenance schedule runs `app:process-digests` every five minutes (it checks each digest's cron string with `dragonmantank/cron-expression`, #286) and `app:embed-articles` and `app:backfill-sentiment` every two minutes with `--max-queue-depth`; both mark the articles (`article.embedding_requested_at`, `sentiment_requested_at`) before dispatching, so no article is queued twice (#253). `EmbeddingBreaker` keeps its state in the DBAL pool `shared_state.cache`, because the backfill runs in another container than the embedding handler
- **Own endpoint**: `AiEndpoint` (env `AI_BASE_URL`, `AI_API_KEY`, `AI_MODELS`, `AI_EMBEDDING_MODEL`) decides where AI requests go. `AiPlatformFactory` builds `ai.platform.app` (the bundle's OpenRouter platform, or the generic OpenAI-compatible one) and the failover chain (`ai.platform.openrouter.failover`; on an own endpoint `ModelFailoverPlatform::$primaryModel` replaces the `openrouter/free` that callers ask for). `ConfiguredModelDiscovery` decorates the discovery with the configured models, `EmbeddingService` and `ApiKeyAiAvailability` read the endpoint. Use `ai.platform.app`, never `ai.platform.openrouter`, for new AI calls. The OpenRouter key is never sent to an own endpoint.
- **Throughput**: `Article::completeEnrichment()` sets the status and `enriched_at` (both handlers that finish an article use it; `setEnrichmentStatus(Complete)` leaves the time empty). `ArticleRepository::getEnrichmentThroughput()` reads the window with DQL (portable to the standalone app's SQLite), `EnrichmentThroughput` computes the median and 90th-percentile wait of AI-enriched articles in PHP; the Twig filter `duration_short` formats it.
- **Call durations**: `ModelFailoverPlatform` times each call through `ModelCallRecorderInterface` (table `model_call`, written with a plain insert so it never flushes the caller's entities; the actual model from the answer, the candidate on failure). `ModelCallStats` (median/p90 via `App\Shared\Util\Percentile`) feeds the table on `/stats/ai`; `app:cleanup` deletes rows after the log retention. Chat and embeddings do not go through the chain and are not timed.
- **Model quality tracking**: `ModelQualityTracker` records accept/reject per model across three categories (`enrichment`, `chat`, `embedding`). Chat and embedding services auto-instrument. `app:ai-model-stats` and `/stats/ai` show per-category quality tables.
- **Embeddings**: one model (`OPENROUTER_EMBEDDING_MODEL`), stored per article in `embedding_model`; vectors of different models are not comparable, so there is no fallback model, `VectorSearchRepository` filters by the configured model and `app:embed-articles` re-embeds vectors of other models. `EmbeddingBreaker` pauses a failing model for 15 minutes after 5 consecutive failures. A vector of another size than `EmbeddingService::DIMENSIONS` is a failure; the breaker also keeps the returned size (no expiry, cleared on success) and the pipeline page shows it (`[data-embedding-dimension-mismatch]`). `Article::$embedding` is mapped as TEXT while the column is `vector(2048)`, so `doctrine:migrations:diff` fails ("Unknown database type vector") — write migrations for `article` by hand.
- **Blocked models**: `OPENROUTER_BLOCKED_MODELS` env var (comma-separated) for persistent manual overrides
- **Sentiment scoring**: AI extracts sentiment (-1.0 to +1.0) in the same enrichment API call (zero extra cost). Rule-based fallback uses ~30 positive/negative keyword lists with title weighted 2x, capped at +/-0.8. The "Mood" range (-10 to +10, `#sentiment-slider` in the `details[data-mood]` menu of `dashboard/index.html.twig`, `assets/ts/sentiment-slider.ts`) re-ranks dashboard articles by sentiment preference; values +/-6-10 also filter opposite sentiment. Chat system prompts adapt tone based on slider position. `app:backfill-sentiment` dispatches async Messenger jobs for existing articles. Pipeline status page tracks scoring progress.

## Mute rules

`MuteRule` (table `mute_rule`, exactly one of keyword, source, category; a CHECK constraint in the migration enforces it) hides articles per user. `MuteRuleRepository::notMutedCondition($articleAlias, $userParameter)` is the one DQL `NOT EXISTS` filter (`LOWER`/`COALESCE`/`CONCAT`/`LIKE`, portable to SQLite); `findPaginated(..., mutedFor:)`, `findByIds($ids, $mutedFor)` and `countUnreadByCategory()` use it; `mutedCondition()` is its opposite (`findMuted()`, the "Hidden in the last 7 days" list on `/mute-rules`) and `MuteRule::matches()` the same test in PHP, to name the rule that hid an article. Keywords are stored lower case and may not contain `%` or `_`. The card's overflow menu (`[data-card-menu]`) mutes a source or category via `app_article_mute` (CSRF `mute_article`); the toast (`mute_rule/_toast.html.twig`, region `#mute-toast` in `base.html.twig`) carries `data-mute-target`, and `assets/ts/mute-from-card.ts` hides the cards whose `data-mute-source`/`data-mute-category` match and shows them again after Undo. Alerts, digests and chat ignore mute rules on purpose. Plan: `docs/todo/package-10-mute-rules.md`.

## Story clusters

`StoryCluster` (`App\Article\Entity`, table `story_cluster`; `article.cluster_id` nullable, `ON DELETE SET NULL`, no setter: members change through `StoryClusterRepository` bulk updates) groups articles of different sources about one event; a cluster exists from its second member on. `App\Article\Cluster\`: `StoryTokenizer` (title as delivered, `title_original` when translated, plus keywords; lower case, stop words from `App\Shared\Text\StopWords`, 6-character stems, a lead of up to three words before the first colon is a rubric, entity tokens from the original-case title), `StorySimilarity` (same fingerprint from another source, or Dice ≥ `MIN_DICE` with shared-token minimums and no entity conflict: each title naming something the other article lacks; German titles, detected by umlauts or common words, only when they share ≤ 2 entities; constants tuned on `tests/Fixtures/Cluster/story-pairs.php` for precision 1.0, guarded by `StorySimilarityFixtureTest`), `RuleBasedStoryClusterer` (`StoryClustererInterface`; 48 h window, 7-day cluster age, a new member must match the first member, merge into the older cluster), `StoryCandidateSet` (recent articles loaded once per fetch, inverted index). Deduplication (`DeduplicationServiceInterface::forSource()` → `SourceDuplicates`, one set per fetch) drops only the same URL (any source; one `IN` query for the feed's URLs) or, for the **same source**, the same fingerprint or a title `similar_text` ≥ 0.85 among its newest 200 articles (one query, on first use); the same item from another source is stored and joins the story. `FetchSourceHandler` clusters each stored article before `ArticleCreated`; a failure is logged and leaves it single. `ArticleCreated::$joinedStory` (the article joined a story with an earlier article) makes `ArticleCreatedMercureSubscriber` publish `story-updated` (`clusterId`, `sourceCount`, `articleCount`, `articleIds`) on `/articles` instead of `created`; `assets/ts/story-badge.ts` updates the card badges (`data-card-cluster`, count in `data-card-cluster-count`) and adds one to a visible member's card, without counting the article in the "N new" pill (`StoryBadgeE2ETest`; `MercureProtocolTest` checks that the dashboard handles every event type). Alerts: `SendNotificationHandler` skips a rule that already matched another member of the story (`NotificationDispatchServiceInterface::hasStoryMatch()`, a `notification_log` row of the rule on another member), checked when the message is handled rather than at `ArticleCreated`, because the first member's notification may still be queued then. Chat: `ArticleSearchTool` keeps the best-scoring member per story (`BestStoryMembers`). `StoryClusterCondition::representative($alias, StoryFilter)` is the DQL condition for one card per story: the member with the lowest id that passes the same filters (build the `StoryFilter` from the parameters the list already binds); used by `findPaginated` (not with a source or the bookmarks), `findForDigest` and `countUnreadByCategory`; the reader API keeps every member. Card badge `data-card-cluster`: a link to the story page (`data-story-open`; `article-reader.ts` shows it in `#reader-pane` from 1280px, `data-reader-story`; key `s`). Story page `/stories/{id}` (`StoryController`, `MarkStoryReadController` `POST /stories/{id}/read` with CSRF `mark_story_read`, both through `StoryResponder`: page `story/show.html.twig`, or only `story/_story.html.twig` for `X-Requested-With`): `ArticleRepository::findStoryMembers($clusterId, $mutedFor)` (report order `COALESCE(published_at, fetched_at)`, mute rules applied, the rest counted as "hidden by your mute rules") → `CoverageComparisonInterface` (`RuleBasedCoverageComparison` in `App\Article\Cluster\`, because Article may not depend on Enrichment; step 5's AI decorator goes in Enrichment) → `StoryCoverage` (members as `CoverageMember`: offset "first"/"+40 min"/"+2 h"/"+3 d", headline and original, "same text as" for an equal fingerprint, "stresses" = keywords no other visible member has, in the first display language; `SentimentSpread`; first report and last update). Members on the page carry `data-story-member`, `data-article-id`, `data-story-id` and the card's `data-lang-*` parts, not `[data-article-card]`, so j/k and the dwell timer skip them; `assets/ts/story-page.ts` opens a member's reader inline and posts "Mark story read" in the background (then fires `story:read`). Read cascade: opening an article of a story in the web app (reader, title or Original link, not the 2-second dwell) posts `/articles/{id}/read?story=1`, and `StoryReadMarkerInterface` (`App\User\Service`) marks every member the user can see; Fever, Google Reader and MCP writes stay per item. Lift (owner decision 2026-12-03): `story_cluster.lifted_at` = report time of the latest member from a source new to the story within 24 h of `first_seen_at` (`StoryLift`, pure, members replayed in id order); `StoryClusterRepository::attach()` recomputes it through `relift()`, so every join, formation and merge (and step 4's embedding joins) lifts the same way. Only `findPaginated`'s newest-first order with one card per story sorts by it (`ArticleRepository::LISTED_AT`, a portable `CASE`; tie-breaker `a.id`); score and mood orders, a source's list and the bookmarks keep the article's own time. The card keeps its own time and shows "new source <time>" (`data-card-lifted`); `story-updated` carries `lifted`, which `mercure-updates.ts` counts once per story in the "N new" pill. Embeddings refine, never required: `GenerateEmbeddingHandler` calls `StoryClusterRefinerInterface::refine($articleId, $model)` after it stores a vector (a failure is logged, the vector stays; Article never reads Chat, the handler passes `EmbeddingServiceInterface::getModel()`). `StoryClusterRefiner` (`App\Article\Cluster\`) uses only vectors of that model (`StoryVectorRepositoryInterface`, plain DQL over the TEXT column, candidates streamed with `toIterable()`, cosine in PHP by `StoryVector`, so SQLite works the same): a member whose cosine is below `StoryDetachRule::LEAD_SIMILARITY` (0.4) to the first member with a vector and below `MEMBER_SIMILARITY` (0.45) to every other member with one leaves (`StoryClusterRepository::detach()`: recount, respan, relift, a story left with one member is deleted; a member with another member's fingerprint and a story whose first member has no vector stay); then an article outside a story joins the story of its best match with cosine ≥ `StoryClusterRefiner::JOIN_SIMILARITY` (0.72) from another source within 48 h (story at most 7 days older), or forms one with it, through `attach()`, and `StoryUpdateAnnouncer` publishes `story-updated` like a rule join. Thresholds calibrated on the dev data (step 4 note in the plan). `app:cluster-articles --since=7d` (rules, then the refiner over the window oldest first; idempotent; relifts every story in the window); `app:cleanup` prunes through `ExpiredArticleRemoverInterface::pruneStories()`. AI coverage (step 5): `App\Enrichment\Coverage\AiCoverageComparison` decorates `CoverageComparisonInterface` and only reads `story_cluster.coverage_text` (`CoverageText::fromStored()`; malformed → rule-based); `CompareCoverageHandler` (`CompareCoverageMessage`, `async_background`) writes it with one call through the failover chain (`AiCoverageWriter`, `CoveragePrompt`), checked by the pure `CoverageQualityGate` (JSON object, overview ≤ 600, known member ids once, notes ≤ 300, ≥ 2 sources; accept/reject recorded in `ModelQualityTracker`), and `StoryCluster::storeCoverage()` sets the text, `coverage_source_count` and `coverage_runs`. `app:compare-coverage` (maintenance schedule every 10 minutes with `--max-queue-depth`, only with AI) queues stories from `CoverageCriteria` (3+ sources, seen in 24 h, no text or +2 sources, < 3 runs, not requested in 30 min), marking `coverage_requested_at` first (`CoverageDispatcher`); `DailyCoverageBudget` counts the jobs per day in `shared_state.cache` against the setting `COVERAGE_DAILY_LIMIT`. The page marks AI text with an "AI" badge (`data-story-overview`, `data-coverage-stresses`, `data-coverage-omits`). Plan and later steps: `docs/todo/package-15-story-clusters.md`.

## Outgoing feeds and API tokens

`ApiToken` (table `api_token`) keeps only the SHA-256 hash (`ApiToken::hash()`) and a 10-character hint of a token (`na_` + 40 hex, shown once: `CreateApiTokenController` leaves it in the session key `ApiTokensController::ISSUED_SESSION_KEY`, not in a flash, because flashes show as toasts on every page). The firewall `feeds` (`^/feeds/`, before `main` in `config/packages/security.php`) is stateless and uses Symfony's `access_token` authenticator (header, then `?access_token=`) with `ApiTokenHandler`, which records the last use at most every five minutes. Feed controllers read the user with `ControllerHelper::getUser()` and pass it as `mutedFor`. `ArticleFeedController` serves `/feeds/{articles,bookmarks}.{json,atom}`, `AlertFeedController` `/feeds/alerts.atom` (the user's alert matches) and `DigestFeedController` `/feeds/digests.atom` (their digests, Markdown as HTML content); `JsonFeedBuilder` writes JSON Feed 1.1, `AtomFeedBuilder`, `AlertAtomFeedBuilder` and `DigestAtomFeedBuilder` Atom 1.0 through `App\Shared\Feed\AtomDocument` (entry ids `tag:<host>,2026:<kind>/<id>`, extension namespace `na:`). The **Subscribe** menu (`api_token/_subscribe_menu.html.twig`, `[data-subscribe]`; in `dashboard/_filter_bar.html.twig`, so it follows the filters, and on `/alerts` and `/digests`; `assets/ts/subscribe-menu.ts`) posts to `SubscribeFeedController`, which issues a token named after the view and renders `api_token/_subscribe.html.twig` with the URLs (Atom only for `feed=alerts|digests`); an existing token cannot fill in a URL (hash only). Tests check Atom output with `App\Tests\Support\AtomSchema` (RFC 4287 RELAX NG in `tests/Support/Schema/atom.rng`, plus the two Schematron rules libxml2 skips). Plan: `docs/todo/package-11-outgoing-feeds.md`.

## MCP server

`symfony/mcp-bundle` (config `config/packages/mcp.php`, routes `config/routes/mcp.php`; PSR-17 factories from `nyholm/psr7` in `config/packages/http_discovery.php`) serves `/mcp` over streamable HTTP; its registry holds only `App\Mcp\`. The firewall `mcp` (`^/mcp(/|$)`, stateless) reuses `ApiTokenHandler` with the header extractor only; `allowed_hosts` is `false` because every request needs a token. Tools are methods with `#[McpTool]` (name, description, `ToolAnnotations`: `readOnlyHint` only on read tools) and `#[Schema]` on parameters (the SDK validates arguments against it and answers a violation with JSON-RPC error -32602); they read the user with `McpCaller::user()`, return `McpJson::text()` (compact JSON) and throw `ToolCallException` for errors the assistant should see (`isError`). Write tools touch only the caller's own rows (bookmarks, read marks, alert rules via `findByUser`/`findByNameAndUser`); `create_alert_rule` validates with `AlertRuleInput`, the same value object as the alert form. Lists pass the user as `mutedFor`. MCP sessions live in files under the cache directory. "Connect an assistant" on `/api-tokens` (`ConnectAssistantController`, CSRF `connect_assistant`, `api_token/_connect_assistant.html.twig`) issues a token named "MCP" and renders the Claude Code command, the Claude Desktop block (`mcp-remote`) and URL/header once; `docs/mcp.md` has a recorded session. `tests/Functional/Mcp/McpServerTest.php` speaks the protocol (initialize, `notifications/initialized`, tools/list, tools/call) with `disableReboot()`, so a service replaced in the container stays for the conversation. Plan: `docs/todo/package-13-mcp-server.md`.

## Reader apps (Fever and Google Reader API)

`App\ReaderApi` serves reader apps (setup per app in `docs/reader-apps.md`, plan `docs/todo/package-14-reader-apps.md`). `/fever/` and `/fever` (`FeverController`) sit behind the stateless firewall `fever`: `FeverKeyExtractor` reads the POST field `api_key`, `FeverKeyHandler` looks it up in `api_token.fever_key` (md5 of `email:token` exactly as the email is shown, set by `ApiToken::issueForReaderApps()`; only tokens from **Reader apps** on `/api-tokens`, `ConnectReaderAppController`, have one). A missing or wrong key gets HTTP 200 and `auth: 0` (`FeverUnauthorized`; the path is `PUBLIC_ACCESS` in access_control and the controller checks the user and ROLE_ADMIN, because a denial through an entry point always ends as 403). `FeverApi` answers the query flags, `FeverItems` (50 per call, `App\ReaderApi\ItemHtml`, shared with Google Reader: AI summary on top, then full HTML, feed content or text, through the reader's sanitizer), `FeverFeeds`, `FeverMarker` (item read/unread/saved/unsaved; feed and group "read before" as one `INSERT … SELECT` in `ReaderArticleRepository`, compared with `fetched_at`, ignoring mute rules like Mark all read). Lists and ids pass the user as `mutedFor`.

Google Reader (`App\ReaderApi\GoogleReader`, controllers in `Controller/GoogleReader/`) sits behind the stateless firewall `greader` (`^/greader(/|$)`): `GoogleLoginExtractor` reads `Authorization: GoogleLogin auth=<token>` or `Bearer <token>` for `ApiTokenHandler`, `GoogleReaderUnauthorized` answers 401 `Unauthorized` as entry point and failure handler (a 4xx from an entry point survives, unlike Fever's 200). `/greader/accounts/ClientLogin` is `PUBLIC_ACCESS`; `ClientLogin` checks `Passwd` (any API token) through `ApiTokenHandler` and compares `Email` case-insensitively, then answers `SID=/LSID=/Auth=` with the token. `ActionToken` derives the 57-character `token` (HMAC of the token hash with `kernel.secret`; write calls check `T` against it). PHP collapses repeated parameters (`i=1&i=2`, `xt`), so `RawParameters` parses the raw query string and form body (`i[]=` too; falls back to the parsed body without a raw one). `StreamId` parses `user/-/state/com.google/{reading-list,read,starred}`, `feed/<source id>` and `user/-/label/<category name>` (also `user/<id>/…`; the label is the source's category everywhere); `StreamQuery` holds `s`, `n` (20, max 10000 for ids and 1000 for contents), `c`, `xt`, `it`, `ot`/`nt` (unix seconds against `fetched_at`, inclusive), `r=o`; an unknown stream throws `InvalidStreamException` (400). `ReaderStreamRepository` (DQL) filters and pages by keyset: `Continuation` is the last id in hex, a page asks for `n + 1` rows. `ItemId` writes `tag:google.com,2005:reader/item/<16 hex>` (contents) and decimal (item refs) and reads both plus bare 16 hex (always hex). `GoogleReaderItem` builds an item (times from `fetched_at`, `published` from `published_at`; no author), `GoogleReaderStreams`, `GoogleReaderFeeds` and `GoogleReaderUnreadCounts` answer the endpoints. Writes are `POST` only (GET is a 405) and go through `ActionTokenGuard` first (`T` trimmed, since Read You keeps the line break of `/token`; missing or wrong: 401 `Unauthorized` with `X-Reader-Google-Bad-Token: true`, on which clients refetch the token). `edit-tag` (`EditTag`: `i`, `a`, `r`; read, starred and kept-unread states with `-` or a user id, `r` before `a`, labels and `tracking-*` ignored) → `GoogleReaderMarker` (the articles `findByIds(…, $user)` returns, so mute rules apply; batches of 1000, one flush each). `mark-all-as-read` (`s` reading list, feed or label, `ts` below 1e11 seconds else microseconds, without it now) → `GoogleReaderMarkAllAsRead` → `ReaderArticleRepository::markReadBefore()` (`ReadBefore::label()` matches the category name; mute rules ignored). Both answer `text/plain` `OK`. `subscription/edit`, `subscription/quickadd`, `rename-tag` and `disable-tag` get a 400 from `UnsupportedWriteController` (sources stay on `/sources`). `tests/Functional/ReaderApi/GoogleReaderWriteTest.php` replays NetNewsWire's and Read You's write calls.

## Key Environment Variables

| Variable | Description | Default |
|----------|-------------|---------|
| `ADMIN_EMAIL` | Default account of `app:create-admin`; demo account of `app:seed-data --with-demo-user` (password `demo`, refused in prod) | `demo@localhost` |
| `OPENROUTER_API_KEY` | OpenRouter API key for AI | (optional — rule-based fallback works without it) |
| `OPENROUTER_BLOCKED_MODELS` | Comma-separated blocked model IDs | (empty) |
| `OPENROUTER_PAID_FALLBACK_MODEL` | Paid model appended to failover chain (e.g. `google/gemini-2.5-flash-lite`) | (empty) |
| `AI_BASE_URL` / `AI_API_KEY` / `AI_MODELS` / `AI_EMBEDDING_MODEL` | Own OpenAI-compatible endpoint, its key, chat models (first one first) and embedding model; replaces OpenRouter when `AI_BASE_URL` is set | (empty) |
| `OPENROUTER_EMBEDDING_MODEL` | Embedding model for semantic search (must return 2048 dimensions; changing it requires `app:embed-articles`) | `nvidia/nemotron-3.5-embed-1b:free` |
| `NOTIFIER_CHATTER_DSN` | Notifier transport DSN | (optional — matches logged as `skipped` without it) |
| `FETCH_DEFAULT_INTERVAL_MINUTES` | Default fetch interval (overridable via Settings UI) | `60` |
| `DISPLAY_LANGUAGES` | Comma-separated display languages (overridable via Settings UI) | `en` |
| `MERCURE_URL` | Internal Mercure hub URL (for publishing); empty drops updates (`OptionalHub`, standalone app) | `http://php/.well-known/mercure` |
| `MERCURE_PUBLIC_URL` | Hub URL for browser SSE; a path is resolved against the page origin | `/.well-known/mercure` |
| `MERCURE_JWT_SECRET` | JWT secret for Mercure publishing | `!ChangeThisMercureHubJWTSecretKey!` |
| `FULL_TEXT_FETCH_ENABLED` | Enable full-text article fetching | `true` |
| `FULL_TEXT_FETCH_TIMEOUT` | HTTP timeout for full-text fetch (seconds) | `15` |
| `FULL_TEXT_RATE_LIMIT_REQUESTS` | Max requests per domain in rate limit window | `2` |
| `FULL_TEXT_RATE_LIMIT_INTERVAL` | Rate limit sliding window (seconds) | `5` |
| `QUEUE_ACCELERATE_THRESHOLD` | Queue depth to start accelerating (try primary free then paid) | `20` |
| `QUEUE_SKIP_FREE_THRESHOLD` | Queue depth to skip free models entirely (use paid only) | `50` |
| `RETENTION_ARTICLES` | Article retention period (overridable via Settings UI) | `90` |
| `RETENTION_LOGS` | Notification/digest log retention (overridable via Settings UI) | `30` |
| `COVERAGE_DAILY_LIMIT` | AI coverage comparisons of stories queued per day (overridable via Settings UI; 0 turns them off) | `40` |
| `SEARCH_REINDEX_DAILY` | Daily full search reindex in the maintenance schedule (the index listener and `app:cleanup` keep the index current; off in the standalone app) | `true` |
| `DATABASE_URL` | PostgreSQL DSN | (set in compose) |

## Front end

Tailwind CSS 3.4 + daisyUI 4.12 are built by Bun from `tailwind.config.js` (no CDN). The build scans `templates/`, `assets/ts/` and `src/` for class names: write class names whole (`'badge-success'`), never assembled (`'badge-' ~ status`), or add them to the `safelist`. After adding a class that no page used before, run `make css-build` (or keep `make css-watch` running), else the dev stack has no style for it.

Themes: `control-dark` and `control-light` (daisyUI custom themes in `tailwind.config.js`). Without a `data-theme` attribute the page follows `prefers-color-scheme`; `assets/ts/theme-toggle.ts` and the inline script in `base.html.twig` store and apply System/Light/Dark (`localStorage.theme`). Use the semantic colours (`base-content`, `primary`, `warning` …), not hex values or low `/opacity` text; new colours need 4.5:1 contrast in both themes. Fonts: IBM Plex Sans/Mono from `assets/fonts` (`font-sans`, `font-mono`). Icons, the web manifest, the service worker (`public/sw.js`, plain JS: static files cache first, pages and `/articles/{id}/content` network first with the last copy kept, htmx/Mercure/POST untouched, `/login` never kept, `/logout` empties the page cache) and `public/offline.html` (self-contained) are static files in `public/`; `assets/ts/pwa.ts` registers the worker, drives "Install app" (`[data-install-app]`) and the offline notice (`[data-offline-notice]`; the worker matches the exact text `data-offline-notice hidden` to mark a kept copy). Service workers need a trusted certificate: the dev stack's self-signed one blocks them, so check offline behaviour with a Chromium started with `--ignore-certificate-errors`. Navigation: the sidebar groups and icons are defined once in `base.html.twig` (`groups`, `icons`) and serve both the desktop sidebar and the mobile drawer; `NavigationExtension::activeItem()` maps a route (family) to its item, so a new page needs an entry there. Below lg the bottom tab bar (`[data-tab-bar]` in `base.html.twig`: Feed, Saved, Ask, System, More) replaces the menu button; a tab lists the sidebar items it stands for, More opens the drawer, and `main` keeps bottom padding for it. Tables: `.table-stack` (`assets/styles/tailwind.src.css`) turns a daisyUI table into cards below md; every body cell needs `data-label` or `data-cell="primary|actions"` (`wide` for long text), `MobileLayoutTest` checks this for each list page. The top-bar status chips come from `PipelineStatusChipsController` (`PipelineStatusSummary`); the pipeline page opens with `PipelineOverview` (one `PipelineState` light and sentence per section, section id `pipeline-<key>`, open when yellow or red; `assets/ts/collapse-anchor.ts` opens a checkbox collapse that a link targets); pages without app chrome override `{% block layout %}` (login). Dashboard filters: `dashboard/_filter_bar.html.twig` (All/Unread/Bookmarked segment, Mark all read) is swapped out of band by `_article_list.html.twig` after each filter request and sits in the toolbar via `display: contents`; `#article-feed` is always rendered so the filters have a target. Touch targets are 44px below 1024px (`h-11 lg:h-8`). Article card (`components/_article_card.html.twig`): meta line, title, 3-line summary, at most three keywords, footer with the tone chip (`article_tone()` in `ArticleExtension`, shown from |0.3|), score chip, Read and bookmark; scripts find its parts by data attributes (`data-article-card`, `data-card-*`, `data-lang-*`), never by utility classes. Read state is `article-read`/`article-unread` (dot and title weight in `app.css`, no opacity). `assets/ts/article-reader.ts` opens `components/_article_content.html.twig` in `#reader-pane` from 1280px (dashboard only) or inline in the card, with keys j/k/o/Esc; it fires `article:opened`, which marks the article read. Other shortcuts (`?`, `/`, `g` + key, `b`, `v`, `s` for the card's story) live in `assets/ts/keyboard-shortcuts.ts`; the `g` targets are read from the links of `components/_shortcuts_dialog.html.twig` (the one list of them, shown with `?`), so a new target is one row there. `main` uses `overflow-x-clip`: `overflow-x-hidden` would make it a scroll container and break every sticky element in the page. Empty states use `components/_empty_state.html.twig` (`message`, optional `hint` and action). Forms: `components/_form_header.html.twig` (back link + h1), `components/_form_section.html.twig` (embed; `id`, `title`, `intro`, block `fields`: heading left, card right) and `components/_form_actions.html.twig`; source, alert and digest each have one `_form.html.twig` for new and edit. The chat page's script is `assets/ts/chat.ts` (tokens over Mercure as plain text, then the server's HTML from the `done` event in `.chat-markdown`, styled in `tailwind.src.css`); the test database has no `chat_messages` table (CI builds it from the mapping), so tests that use the store create it. The digest schedule is described by `DigestScheduleDescriber` (Twig `digest_schedule()`, preview route `app_digests_schedule_preview`).

## Guidelines

- `.claude/coding-php.md` — PHP coding rules (includes scaffolding commands)
- `.claude/coding-typescript.md` — TypeScript conventions
- `.claude/testing.md` — Testing & code quality
- `.claude/architecture.md` — Architecture reference
- `docs/common-patterns.md` — Common patterns and custom make commands

## Specialized Agents

| Agent | File | Purpose |
|-------|------|---------|
| `architect` | `.claude/agents/architect.md` | Architecture decisions, pattern selection, bounded contexts |
| `product-owner` | `.claude/agents/product-owner.md` | Feature prioritization, requirements, user stories |
| `senior-developer` | `.claude/agents/senior-developer.md` | Implementation, PHP+TypeScript, Symfony expertise |
| `qa-specialist` | `.claude/agents/qa-specialist.md` | Testing, code review, quality gates |

## Slash Commands

| Command | Description |
|---------|-------------|
| `/quality` | Run full quality pipeline, iteratively fix until green |
| `/fix-issue <number>` | Fetch GitHub issue, implement, test, PR — end to end |
| `/review` | Review current branch using QA Specialist agent |
| `/browse [--screenshot] <path>` | Browse the running UI via Playwright, return page text |

## Browser Tools (Playwright MCP)

PO and QA agents have access to interactive browser tools via the Playwright MCP server (`.mcp.json`). These support persistent sessions, clicking, scrolling, form filling, and screenshots — unlike `/browse` which is a single-shot text dump.

Key tools: `browser_navigate`, `browser_snapshot`, `browser_click`, `browser_take_screenshot`, `browser_evaluate`, `browser_wait_for`, `browser_fill_form`, `browser_run_code`.

Login required: navigate to the app URL first, then use `browser_fill_form` to log in. Session persists across tool calls.

## Agent Handoff Workflow

For multi-step features, agents communicate through structured files in `.claude/handoff/`:

| File | Writer | Reader | Purpose |
|------|--------|--------|---------|
| `ARCHITECT-BRIEF.md` | architect | senior-developer, qa-specialist | What to build |
| `REVIEW-REQUEST.md` | senior-developer | qa-specialist | What was built |
| `REVIEW-FEEDBACK.md` | qa-specialist | senior-developer, architect | Review verdict |
| `BUILD-LOG.md` | architect | all | Step history + known gaps |
| `SESSION-CHECKPOINT.md` | architect | all | Cross-session resume state |

Flow: architect writes brief → senior-developer builds → qa-specialist reviews → architect deploys.

## Token Discipline — Always Active

```
Is this in a skill or memory?   → Trust it. Skip the file read.
Is this speculative?            → Kill the tool call.
Can calls run in parallel?      → Parallelize them.
Output > 20 lines you won't use → Route to subagent.
About to restate what user said → Delete it.
```

Grep before Read. Never read a whole file to find one thing.

## Workflow Expectations

- Run `make quality` after every code change — do not consider a task complete until it passes
- Run `make test-unit` during development — fast feedback, low token cost
- Run `make test` once before final commit — includes integration/functional tests
- Run `make prod-smoke` when a change touches the Dockerfile, a compose file, the entrypoint, assets or env handling — the production image has no source mount, no `.env.local` and no dev tools, so the dev stack does not show whether it still works
- Run `make infection` before submitting PR — catches mutation MSI failures early (saves ~20K tokens per CI fix round)
- One issue per branch — do not bundle unrelated changes
- Scope lock: when you find unrelated issues during work, log them in `docs/todo/` or create a GitHub issue — do not fix inline
- Use `make sf c="make:entity"` to scaffold entities — never write entity + repository files manually
- Always spawn implementation agents in foreground, never background (they need tool approval)
- **Screenshots required for UI features**: use Playwright MCP tools only (`browser_navigate` + `browser_take_screenshot`) — never use raw headless Chrome CLI. Save to `docs/screenshots/`. In PR descriptions, reference images as `![alt](docs/screenshots/filename.png)` (relative path) — never use `raw.githubusercontent.com` branch URLs (they break after squash-merge). Login: `demo@localhost` / `demo` (dev account from `app:seed-data --with-demo-user`)

## Hard Rules

- No `DateTime` — use `DateTimeImmutable` via `ClockInterface` only
- No `var_dump` / `dump` / `dd` / `print_r`
- No `empty()` — use explicit checks
- No `ignoreErrors` in phpstan.neon
- No YAML for Symfony config — PHP format only
- No `time()` / `date()` / `strtotime()` — use `ClockInterface`
- Interface-first: all service and repository boundaries defined by interface
- No direct `EntityManagerInterface` in services/handlers — use repository interfaces
- Conventional Commits: `feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`
