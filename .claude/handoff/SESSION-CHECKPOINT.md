# Session Checkpoint

*Read this before reading anything else. If it covers current state, skip BUILD-LOG.*

---

## Where We Stopped

*Updated 2026-12-02: packages 1–5 complete. Package 6: UX audit done (`docs/ux/audit-2026-12.md`, 28 findings, stage plan in its section 5). The user chose variant B (Control Room) from the design canvas https://claude.ai/artifact/1SQeQLJN69acSiKDikSp1J, with a light counterpart theme (prefers-color-scheme), A's tone chips ("Upbeat +0.6") and the reader pane only from ~1280px. Merged: stage 1a (self-hosted Tailwind, #281), 1b (themes, IBM Plex, icons, #282), 3a (grouped sidebar + rail + mobile drawer, top-bar pipeline status chips via htmx `/settings/pipelines/status`, language/theme in account menu, sign-in layout, #283), 3b (feed header line + category chips + segmented All/Unread/Bookmarked toolbar, confirm for Mark All Read, search with one input/category chips/result count/empty states, settings in five sections incl. AI & privacy, notification log banner; UX-12, 19, 21, 22). #287 (scheduled digests never ran: `app:process-digests` was in no schedule and `dragonmantank/cron-expression` was missing), 3c (source/alert/digest forms in sections via `components/_form_section.html.twig`, digest schedule presets + plain-language preview + validation, OPML "Check file" dry run; UX-23). Next: 4 mobile (bottom tab bar Feed/Saved/Ask/System/More, responsive tables), then 2 article card. Known gaps: after Mark All Read the header and chip counts stay stale until reload (#285); the create forms for sources, alerts and digests have no CSRF token (#288).*

Claude leads development autonomously since 2026-12-01 (PRs and merges without asking; the user contributes ideas). Rollback tag before this phase: `pre-upgrade-2026-12-01`.

**Done**

- Package 1 merged: #245 — Symfony 8.0 → 8.2, Doctrine, PHPUnit 13.4, PHPStan 2.3, Rector 2.9, ECS 13.3, Infection 0.35, mercure-bundle 0.7, readability.php 4, Loupe 1.1. Dependabot #244 closed as superseded.
- Competitor analysis committed in package 5: `docs/research/competitor-analysis-2026-12.md` (ranked shortlist of 15 features, five personas). The product-owner agent uses the personas; `PITCH.md` "How It Compares" replaces the outdated table.

**Uncommitted local files that are not Claude's**: `.claude/handoff/REVIEW-FEEDBACK.md` (modified) and `docs/screenshots/*.png` (untracked). Never stage them; stage by explicit path only.

---

## What Was Decided

Package order (one PR each, CI green, browser check, then merge; strictly one after the other):

1. ~~Symfony 8.2 and tooling~~ — done (#245).
2. Small fixes found during package 1, before the AI upgrade (do them in this order):
   - ~~#248 search reindex memory~~ — merged (#251).
   - ~~#249 one search index for web container and workers~~ — merged (#252).
   - ~~#250 scheduled work never ran~~ — merged (#254): worker consumes `scheduler_fetch` and `scheduler_maintenance` (dev and prod); both schedules are stateful (DBAL cache pool `scheduler_state.cache`, table `cache_items`) because the hourly worker restart reset every interval (60-minute sources were never fetched); cleanup rewritten (`ExpiredArticleRemover`: batches, dependent rows first, bookmarked articles kept, search index cleaned). Backfills removed from the schedule, follow-up #253 (queue-aware). Local stack: retention set to 3650 days for articles and logs (user decision, `setting` table), so nothing is deleted locally.
   - ~~#246 Mercure~~ — merged (#255): all workers publish to `http://php/.well-known/mercure` with the hub's secret (dev and prod, `ComposeMercureTest`), `MERCURE_PUBLIC_URL` is the path `/.well-known/mercure`, `HubPublishTest` publishes to the real hub.
   - ~~#256 Mercure protocol 1.0~~ — merged (#257): Caddyfile `issuer https://news-aggregator.internal { publisher/subscriber jwt }` without compatibility mode, bundle `jwt.claims` (iss, sub, client_id), browser `match=` instead of `topic=` (dashboard and chat), `MercureProtocolTest`. Hub and workers must restart together.
3. `symfony/ai-*` 0.6 → 0.15, in three PRs:
   - ~~#258 the upgrade itself~~ — merged (#261): `TextDelta` streaming, `Agent(toolbox:)`, `asText()`, `Model|string` in `ModelFailoverPlatform`, tests on `MockPlatformFactory` + `tests/Support/MockPayload`. `symfony/ai-chat` stays (abandoned on Packagist, but its replacement only comes with 1.0, which also makes `MessageBag` immutable and moves the message store).
   - ~~#259 agent chat (`POST /chat/message`, not used by the UI)~~ — merged (#262): `ModelFailoverPlatform` forces evaluation with `getResult()` instead of `asText()` (a tool call is a valid answer); tool-only models (tools but no `max_tokens` in `supported_parameters`) are filtered from the tool-calling list; `maxToolCalls` 5; `set_time_limit(120)`. Open finding, noted in #112: the failover stops the whole chain on any 429, but OpenRouter also returns 429 when only one model's upstream provider is rate limited ("Rate limit exceeded. Provider returned error"); the streaming chat tries the next model, the failover (agent chat, enrichment) gives up.
   - ~~#247 embeddings~~ — merged (#263): single model `OPENROUTER_EMBEDDING_MODEL` (default `nvidia/nemotron-3.5-embed-1b:free`, 2048 dimensions), `article.embedding_model` column, search filtered by model, `EmbeddingBreaker` (5 failures → 15 minutes pause), `app:embed-articles` re-embeds vectors of other models. Local stack after the change: 11,333 outdated vectors and ~5,500 articles without one — they are refilled by #253 (queue-aware backfill on the maintenance schedule), do not dispatch them all at once: embedding jobs share the `enrich` queue, and a deep queue switches enrichment to the paid model.
4. Infrastructure, in four PRs (in this order, so that each later step is checked by the earlier ones):
   - ~~#264 GitHub Actions bumps~~ — merged (#265); Dependabot #16–#19 and #232 closed as superseded.
   - ~~#260 compose~~ — merged (#269): dev workers get no application settings from Compose (Dotenv reads `.env.local`), worker healthchecks disabled, `MissingApiKeyWarningListener`, `ComposeEnvironmentTest`; the weekly Security workflow runs again (`composer audit --abandoned=report`, because `symfony/ai-chat` is abandoned until symfony/ai 1.0).
   - ~~#266 production image~~ — merged (#271). The production start was broken in several ways, all fixed: no compiled TypeScript in the image (new `assets_builder` stage, Bun), `.env.local` never reached the containers (`env_file: ${APP_ENV_FILE:-.env.local}` on all four services, `APP_ENV: prod` forced), missing `CADDY_MERCURE_JWT_SECRET` crash-looped Caddy (now `${VAR:?}` with a message), healthcheck used `curl` (now PHP), workers raced for the queue table on first start (entrypoint runs `messenger:setup-transports`, workers wait for a healthy php), image name fixed to a local build (`APP_IMAGE`), `init.sql` mount moved to the dev override. `tests/smoke/production.sh` + `make prod-smoke` + CI job `Production Image` + smoke step in the publish workflow. Follow-up #270: first-run admin account (`ADMIN_PASSWORD_HASH` is dead, seed password is `demo`, no first fetch after seeding).
   - ~~#267 PHP 8.5 and a pinned base image~~ — merged (#272): `dunglas/frankenphp:1.14-php8.5` (PHP 8.5.13), Rector `withPhpSets(php85: true)` applies every PHP set up to 8.5 (constructor promotion skipped for Doctrine entities: it split the mapping and dropped covered MSI below 90 %), `BaseImageTest`.
   - #253 queue-aware backfills: transport `async_background` (embedding + sentiment jobs, consumed by the enrichment worker before `async_enrich`), maintenance schedule every 2 minutes with `--max-queue-depth`, `article.embedding_requested_at` / `sentiment_requested_at`, breaker state in DBAL pool `shared_state.cache`. A paid embedding model stays a user decision (documented in README "Backfills").
   - #270 merged (#275). #274 merged (#276): `fetch` schedule = one `DispatchDueSourcesMessage` per minute; `SourceFetchDispatcherInterface` queues fetches and sets `source.fetch_requested_at` (migration `Version20261202100000`); create, OPML import, seed, "Fetch", "Fetch all" and `app:fetch-sources` use it. Local test DB has no migration table: add columns to `app_test` by hand (psql), run DB suites with `DATABASE_URL` pointed at `database` instead of `pgbouncer`, e2e needs `PANTHER_CHROME_ARGUMENTS` as in CI.
   - #273 merged (#278): Handelsblatt failed because the sanitizer dropped Angular custom elements with their children (extractor now turns them into divs; `max_input_length` 1,000,000). MarketWatch (401), Kicker (403), Le Monde (402) are bot protection/paywall: full text switches off after 10 failures in a row (`source.full_text_failure_streak`, `full_text_disabled_at`, migration `Version20261202140000`), "off (failing)" on the sources page. Banner counts 24 hours. The DI deprecation comes from `cmsig/seal-symfony-bundle` 0.12.19 (upstream). Old failed articles were not re-queued (no command for it; the feed text is shown).
   - Follow-ups, in this order: #270 first-run account (`app:create-admin`, `app:seed-data` without account unless `--with-demo-user`, first fetch right after seeding); #274 fetch schedule built only at worker start (new sources, deleted sources and interval changes take effect only after the hourly restart; proposal: one recurring "dispatch due sources" message); #253 queue-aware backfill; #273 full-text extraction fails for almost every article of Handelsblatt, Le Monde, Kicker and MarketWatch.
5. ~~Product-owner agent with the five personas from the analysis; commit the analysis; update PITCH.md claims that no longer hold (section 7 of the analysis).~~ — done.
6. UX audit with Playwright per persona (desktop and mobile), then a design direction shown to the user as a preview with 2–3 variants — the one point where the user's opinion is asked — then redesign in stages (tokens/theme, article card, navigation, mobile), each PR with before/after screenshots.
7. Features from the shortlist; small independent starters: PWA, keyboard shortcuts, feed discovery, multi-arch image. Later: own LLM endpoint (Ollama/OpenAI-compatible), outgoing feeds with API tokens, story clustering, Google-Reader-compatible API.

User ideas placed in the roadmap: UX/UI redesign (step 6); Tauri 2 + WebAssembly as a client option — note it in epic #230 as an alternative to Perry, after PWA and the sync API.

Working rules agreed with the user: plan first, small packages that can be verified alone and visually; use the home plugins (`request_compact` after each package, subagents for mechanical loops, home-sparen Playwright); a 10-minute cron in the session checks for idle or stuck subagents.

---

## Still Open

- UX finding for package 6: success-rate badges in the sources table overflow with 4-digit counts (visible in `docs/screenshots/sources-full-text-failing.png`).
- Unrelated findings from package 1, no issue yet: functional tests leave sources behind in `app_test` (710 rows, makes `make test` run out of memory locally); `phpstan.neon` has two `ignoreErrors` entries although CLAUDE.md forbids them; 143 PHPUnit notices about mocks without expectations; Tailwind is loaded from the CDN ("should not be used in production" console warning); local e2e `DashboardE2ETest::testCategoryFilter` fails locally but passes in CI.
- Releases (`v*` tags trigger the Docker publish workflow) still need the user's confirmation.
- Measured on 16.6k articles (Loupe 1.1): reindex of an up-to-date index ~10 s / 23 MB (119 MB peak when a document changed); build from an empty index 437 s / 253 MB peak; index 720 MB (format, not fragmentation).
- Production checks: `make prod-smoke` (own Compose project `news-aggregator-smoke`, ports 18180/18443, `SMOKE_KEEP=1` keeps it running for a browser check). Side findings without an issue: no favicon (404 on every page), the sidebar shows icon and label on separate lines.
- Gotchas: the entrypoint is copied into the image, so entrypoint changes need `docker compose build php`; a hook blocks shell commands that combine `git push` with the word "main" (push the branch and create the PR in separate commands); `rm -rf` is blocked (use `gio trash`, which does not work under `/tmp`); the Caddyfile is a single-file bind mount, so after editing it recreate the container (`docker compose up -d --force-recreate --no-deps php`), a restart is not enough; the Playwright `browser_*` tools reject the self-signed certificate (use a context with `ignoreHTTPSErrors`); never put the local hostname or user name into issues, PRs or comments. Browser tests on the Docker host: Chromium aborts every open connection with `net::ERR_NETWORK_CHANGED` when a container starts or stops (SSE reconnects after 3 s, a running `fetch` fails) — do not start or stop containers during a browser check, and expect noise from other projects' containers. Stopping a worker mid-message leaves the message marked as delivered for an hour (`messenger_messages.delivered_at`). **Start or recreate containers with `make up` (or `docker compose --env-file .env.local …`)**: a plain `docker compose up` drops the values Compose itself interpolates from `.env.local` (the local `SERVER_NAME`, ports); application settings reach the containers either way since #260. To try a worker without touching the real queue, point it at the test database (`--entrypoint sh … 'export DATABASE_URL=$(printf %s "$DATABASE_URL" | sed "s#/app?#/app_test?#"); php bin/console messenger:consume …'`); `MESSENGER_TRANSPORT_DSN` is not used by the transports, and `APP_ENV=test` hides everything below error level. For chat checks prefer curl (login with cookie jar, `curl -N` on `/.well-known/mercure?match=/chat/<id>`, POST `/chat/stream`): other projects' containers restart every few seconds on this host and abort browser requests. Free models can take 80 s per enrichment call.
- A registered temporary git worktree remains at the session scratchpad (`.../scratchpad/ci-repro`); `git worktree prune` removes the entry once the directory is gone.

---

## Resume Prompt

Copy and paste this to resume:

---

You are the lead on the News Aggregator project. Read `.claude/handoff/SESSION-CHECKPOINT.md` — that is your state. Continue with the first open item under "What Was Decided". Do not read anything else unless the checkpoint tells you to.
