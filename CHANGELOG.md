# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Alert rule form: the server now refuses a minimum severity outside 1 to 10 and a cooldown under one minute (it only checked the name and the type before); an empty number field takes the default.
- Chat (#339): answers are shown formatted instead of as raw Markdown (`ChatMarkdownRenderer`: CommonMark, raw HTML escaped, unsafe links dropped, images as links, links with `rel="noopener noreferrer"`); the stream's `done` event and `/chat/history/{id}` carry the HTML. The sources of an answer are kept in the assistant message's metadata (`ChatSources`), so a conversation reopened from History shows them again. The send button shows a right-pointing paper plane instead of a shape that read as a warning sign. The page script moved from the template to `assets/ts/chat.ts`.

### Changed

- Story clusters keep duplicates (package 15 step 2): deduplication drops only the same URL or, within the same source, the same fingerprint or a title at least 85 % similar among the source's newest 200 articles (`SourceDuplicates`, two queries per fetch instead of three per item); the same item from another source is stored and joins its story. A new story member updates the story's "N sources" badge over Mercure (`story-updated` on `/articles`, `assets/ts/story-badge.ts`) instead of counting in the "N new" pill. An alert rule that matched one article of a story skips the others (`SendNotificationHandler`). The chat's article search keeps the best article per story. `AiDeduplicationService`, a placeholder that never called a model, is removed.

### Added

- AI coverage comparison of stories (package 15 step 5): stories with 3 or more sources get an overview and, per article, what it stresses and leaves out (`AiCoverageComparison` reads the stored `story_cluster.coverage_text`; the page never calls a model). `app:compare-coverage` runs every 10 minutes with an AI endpoint and queues `CompareCoverageMessage` on `async_background` for stories seen in the last 24 hours without a text or with 2 more sources since the last one, at most 3 texts per story and `COVERAGE_DAILY_LIMIT` jobs a day (new setting, default 40). One call per story through the failover chain; `CoverageQualityGate` rejects malformed answers, unknown or repeated article ids and overlong texts, and a failed or rejected call leaves the rule-based view. New column `story_cluster.coverage_runs`.
- Embeddings refine the stories (package 15 step 4): once `GenerateEmbeddingHandler` has stored a vector, `StoryClusterRefiner` compares it in PHP (cosine over the TEXT column, candidates streamed, only vectors of the configured model, so it runs on SQLite too). An article outside a story joins the story of its most similar article from another source within 48 hours at cosine ≥ 0.72, or forms one with it, so coverage in other languages joins (through `attach()`, so counts and the lift update, and `story-updated` is published); a member the title rules put in by mistake leaves at cosine < 0.4 to the first member and < 0.45 to every other member (not a fingerprint copy; a story left with one member is deleted). Thresholds calibrated on the dev data. `app:cluster-articles` runs the refiner after the rules. A failing refinement is logged and keeps the vector.
- Stories move up when a new source joins (package 15 step 3b, owner decision 2026-12-03): in the newest-first feed (dashboard, outgoing feeds, MCP `latest_articles`) a story's card sorts by `story_cluster.lifted_at`, the report time of the latest member from a source not yet in the story within 24 hours of its first report (`StoryLift`); further articles of a source already in it and later joins do not lift it. The score and mood orders are unchanged; the list gets the article id as the last tie-breaker. The card keeps its own time and adds "new source <time>". The Mercure `story-updated` event carries `lifted`, and the "N new" pill counts a lifted story once. `app:cluster-articles` sets the lift for stories formed before (migration adds `lifted_at`).
- Story page and coverage comparison (package 15 step 3): the "N sources" badge links to `/stories/{id}` (in the reader pane from 1280px, key `s`), which lists the visible members in report order with the time since the first report, tone chip, headline in the display language with the original, summary, "Same text as" for wire copy and "Stresses" (keywords no other member has), and a header with sources, first report, last update and the tone spread (`RuleBasedCoverageComparison` behind `CoverageComparisonInterface`). Members hidden by mute rules stay hidden and are counted. Opening an article of a story in the web app marks every visible member read (`/articles/{id}/read?story=1`, `StoryReadMarker`); "Mark story read" on the page does it for the whole story. Fever, Google Reader and MCP writes stay per item.
- Story clusters, rule-based (package 15 step 1): articles of different sources about the same event share a `story_cluster` (`article.cluster_id`, `ON DELETE SET NULL`). `RuleBasedStoryClusterer` runs in `FetchSourceHandler` before `ArticleCreated`: same fingerprint from another source, or Dice ≥ 0.4 over title and keyword tokens with at least three shared, two of them from the titles and one outside a rubric such as "Ukraine-Krieg:", and no entity conflict (each title names something the other article lacks, e.g. "Merz trifft Macron in Paris" / "… Meloni in Rom"); candidates published within 48 hours (one query per fetch, inverted token index); a story takes no members after seven days and each new one must match the first member; matches in two stories merge them into the older one. `StoryClusterCondition` shows one card per story in the dashboard, the outgoing feeds and MCP `latest_articles`, and counts stories in the unread counts and the digest selection (the first member that passes the list's filters stands for the story, so a muted or read first source never hides it); a source's list and the bookmarks show every article. Card badge "N sources" (`data-card-cluster`). `app:cluster-articles --since=7d` groups stored articles; `app:cleanup` deletes stories with fewer than two articles left. `App\Shared\Text\StopWords` (EN/DE/FR) replaces the two stop word lists of keyword extraction.
- README: direct download links for the newest standalone app (APK, Windows setup and MSI, macOS DMG, Linux AppImage and .deb) at the top and in the download table. The release job copies the installers without the version in their names to the fixed release `app-updates`, so the links always get the latest `app-v*` build.
- MCP server for assistants (package 13 step 1): `/mcp` (streamable HTTP, `symfony/mcp-bundle` 0.15 with `nyholm/psr7`) behind the stateless firewall `mcp`, which signs in with the API tokens of the feeds (Bearer header only). Read tools in `App\Mcp\Tool\ArticleTools`: `search_articles` (the chat's hybrid search), `latest_articles` (category, unread only, bookmarked only) and `get_article` (text and the user's read and bookmark state); lists leave out muted articles. Articles as compact JSON (`App\Mcp\McpArticle`). README: "Assistants (MCP)" with the setup for Claude Code and Claude Desktop.
- MCP write tools (package 13 step 2): `bookmark_article` (set or remove, idempotent) and `mark_read` (up to 50 ids) in `App\Mcp\Tool\ArticleStateTools`, `list_alert_rules` and `create_alert_rule` (keywords required, optional AI severity check) in `App\Mcp\Tool\AlertRuleTools`; they only touch the token user's own state. `App\Notification\ValueObject\AlertRuleInput` validates alert rules for the form and the tool alike.
- MCP alert and digest tools (package 13 step 3): `recent_alert_matches` (`AlertMatchTools`, the rows of `/feeds/alerts.atom`) and `latest_digest` (`DigestTools`, the newest digest or the newest of one by name, as Markdown with a link to it); `DigestLogRepository::findRecentForUser()` takes an optional digest configuration.
- Connect an assistant (package 13 step 4): a section on `/api-tokens` issues a token named "MCP" (`ConnectAssistantController`) and shows, once, the `claude mcp add` command for Claude Code, the `mcp-remote` block for Claude Desktop and URL, transport and header for other clients (`api_token/_connect_assistant.html.twig`; the copy buttons also copy text areas). `docs/mcp.md` describes the setup and shows a recorded session; `PITCH.md` lists the MCP server. Package 13 is complete.
- Fever API for reader apps (package 14 step 1): `/fever/` (`App\ReaderApi`, firewall `fever`) with groups, feeds, items (`since_id`, `max_id`, `with_ids`), unread and saved ids and `mark` for items, feeds and groups; items carry the AI summary on top of the sanitized full text; mute rules apply. API tokens issued under **Reader apps** on `/api-tokens` (`ConnectReaderAppController`) also store the Fever key (`api_token.fever_key`, md5 of `email:token`).
- Google Reader API for reader apps, read part (package 14 step 2): `/greader/accounts/ClientLogin` (email and API token, answers `Auth=<token>`) and `/greader/reader/api/0/{token,user-info,subscription/list,tag/list,unread-count,stream/items/ids,stream/items/contents,stream/contents}` behind the stateless firewall `greader` (`Authorization: GoogleLogin auth=<token>` or `Bearer`, 401 otherwise) for NetNewsWire, Capy Reader, FeedMe, NewsFlash and Read You. Streams: reading list, read, starred, `feed/<id>`, `user/-/label/<category>`, with `n`, `xt`, `it`, `ot`, `nt`, `r=o` and a keyset continuation; item ids in long, decimal and short hex form; repeated parameters are parsed from the raw query string and body (`RawParameters`). Items share the Fever HTML (`App\ReaderApi\ItemHtml`, was `FeverItemHtml`); mute rules apply. **Reader apps** on `/api-tokens` also shows the Google Reader server URL.
- Google Reader API for reader apps, write part (package 14 step 3): `POST /greader/reader/api/0/edit-tag` (several `i` in any id form; `a`/`r` with the read and starred states, `kept-unread` added means unread, labels and `tracking-*` are ignored; only articles the token user sees; `GoogleReaderMarker`, `EditTag`) and `POST /greader/reader/api/0/mark-all-as-read` (`s` reading list, `feed/<id>` or `user/-/label/<name>`, `ts` in microseconds or seconds, else now; Fever's one-statement "read before", which now also takes a category name; `GoogleReaderMarkAllAsRead`). Both answer `OK` and need the action token `T` of `/token` (`ActionTokenGuard`, trimmed, since Read You sends the line break; 401 with `X-Reader-Google-Bad-Token: true` otherwise); GET is a 405. `subscription/edit`, `subscription/quickadd`, `rename-tag` and `disable-tag` answer 400 (sources are managed on `/sources`). Functional tests replay NetNewsWire's and Read You's write calls.
- `docs/reader-apps.md` (package 14 step 4): setup per reader app (account type, server URL), what syncs over Fever and Google Reader, and curl checks; `PITCH.md` lists the client sync API as shipped.

- Alert and digest feeds (package 11 step 4): `/feeds/alerts.atom` (the token user's alert matches, `AlertAtomFeedBuilder`) and `/feeds/digests.atom` (their digests with the Markdown as HTML content, `DigestAtomFeedBuilder`); `App\Shared\Feed\AtomDocument` writes all three Atom feeds. The alert rules and digest pages get the **Subscribe** menu (`api_token/_subscribe_menu.html.twig`), which issues an Atom-only token URL. `PITCH.md` lists outgoing feeds in the comparison. Package 11 is complete.

- First release of the standalone app, `app-v0.2.0`: downloads for Android, Windows, macOS and Linux in the README, with how to open the unsigned Windows and macOS builds (package 12 step 4)

- The standalone desktop app checks on start for a newer release (`latest.json` on the release `app-updates`, verified with the updater public key), asks and installs it, then restarts (`tauri-plugin-updater`, `src/updates.rs`); the manifest also names the installer per type, so an MSI installation gets the MSI (package 12 step 3)

- Releases of the standalone app: a tag `app-v<x.y.z>` builds the desktop bundles with updater signatures and an arm64 APK signed with the release key, publishes them as a GitHub pre-release and puts `latest.json` on the fixed release `app-updates`; `workflow_dispatch` with `sign=true` is a dry run (package 12 step 2)

- CI builds of the standalone app for Linux (`.deb`, AppImage), Windows (`.msi`, NSIS) and macOS (`.dmg`), each started once on the runner (`desktop/standalone/tauri/ci-smoke.sh`); the bundles are workflow artifacts on PRs that touch `desktop/standalone/` (package 12 step 1)

- README: the standalone app (Android and desktop, PHP in WebAssembly with SQLite in Tauri 2, no server) is named in the introduction, gets its own section before the feature list with the APK download and its limits, and leads the feature list.
- Subscribe from the feed (package 11 step 3): a **Subscribe** menu in the dashboard toolbar issues a token for the current view (all articles, the category or the bookmarks; `POST /api-tokens/subscribe`, `SubscribeFeedController`, CSRF `subscribe_feed`) and shows its Atom and JSON URLs once. README: "Subscribe from the feed" and a Glance snippet for both feeds.
- README: the feature list covers what shipped since it was written (chat assistant, Atom and bookmark feeds, mute from the card, model failover, own endpoint, AI statistics, pipeline status, mobile layout, desktop and Android app); new section "Chat Assistant (Ask)" with a screenshot.
- Atom feeds (package 11 step 2): `/feeds/articles.atom` (same `?category=` and `?limit=`) and `/feeds/bookmarks.atom` (`AtomFeedBuilder`, RFC 4287: summary, category and keywords as `atom:category`, source, score and sentiment in the `na:` namespace, tag URIs as entry ids); `/feeds/bookmarks.json` as well. One `ArticleFeedController` serves both formats (route `app_feed_articles` replaces `app_feed_articles_json`); the token page lists the Atom and the JSON URL. Tests validate the output against the RFC 4287 schema (`tests/Support/Schema/atom.rng`).
- API tokens and a JSON Feed (package 11 step 1): `/api-tokens` issues read-only per-user tokens (`api_token`, hash only, migration `Version20261203190000`); the stateless firewall `feeds` (`^/feeds/`, Symfony `access_token` with header or `?access_token=`, `ApiTokenHandler`) signs in their user; `GET /feeds/articles.json` (`JsonFeedBuilder`) returns the user's articles as JSON Feed 1.1 with mute rules applied.
- `PITCH.md`: the comparison lists mute rules and the own LLM endpoint; "Where it lags" drops what shipped (own endpoint, PWA, keyboard navigation, mute rules). Package 10 is complete.
- Hidden articles on `/mute-rules` (package 10 step 3): "Hidden in the last 7 days" lists the latest 50 articles the user's rules hid (`ArticleRepositoryInterface::findMuted()`, `MuteRuleRepository::mutedCondition()`), each with the first rule that hides it (`MuteRule::matches()`/`firstMatching()`).
- Mute from the article card (package 10 step 2): the card's `⋯` menu mutes its source or category (`POST /articles/{id}/mute/{source|category}`, `MuteFromArticleController`); the matching cards leave the page at once (`assets/ts/mute-from-card.ts`) and a toast offers Undo, which deletes the rule and brings them back.
- Mute rules (package 10 step 1): `/mute-rules` hides a user's articles that contain a keyword or come from a source or category (`mute_rule`, migration `Version20261203140000`). The dashboard, search results and unread counts leave them out with one DQL condition (`MuteRuleRepository::notMutedCondition()`); alerts, digests and chat still see them.
- Status first on the Pipeline Status page (UX-24): a light and a sentence per pipeline at the top (`PipelineOverview`, `PipelineState`), with the worst light as the headline. Sections with a yellow or red light start open, the others closed; a line of the overview opens its section (`assets/ts/collapse-anchor.ts`). The back arrow to the settings is gone, the sidebar marks the page.
- Call durations per model (package 9 step 5): the failover chain records each completion call (`model_call`, migration `Version20261203120000`), and `/stats/ai` shows calls, failures, median and 90th-percentile duration per model over the last 24 hours. `app:cleanup` deletes the records after the log retention.
- Embedding dimensions (package 9 step 4): when the embedding model returns vectors of another size than the `article.embedding` column (2048), the Pipeline Status page names the model and the size it returned, until the model succeeds again (`EmbeddingBreaker::recordDimensionMismatch()`). The README explains how to change the column for such a model.
- Own OpenAI-compatible endpoint (package 9 step 3): `AI_BASE_URL` sends enrichment, chat, alerts, digests and embeddings to an own server such as Ollama, LM Studio, vLLM or llama.cpp, with `AI_MODELS` as the failover chain, an optional `AI_API_KEY` and `AI_EMBEDDING_MODEL`. The OpenRouter key never goes to that host. The settings page shows the endpoint and its models.
- Throughput on the Pipeline Status page (package 9 step 2, #112): articles enriched in the last 24 hours, per hour, and the median and 90th-percentile wait from the fetch to the end of the AI enrichment. Articles remember when their enrichment completed (`article.enriched_at`, migration `Version20261203100000`).
- Dependabot watches the Cargo crates of both Tauri apps and the Bun packages (Tailwind build, shell start page, php-wasm runtime), monthly and grouped.
- `docs/desktop.md`: findings of the Tauri spike (package 8d): the thin shell and the standalone app compared, certificates, notifications, upkeep, update path, security notes, and the recommendation to keep Tauri instead of a Perry rewrite.
- An aarch64 build of the standalone Android app (package 8c step 14): `--build-arg TARGETS=aarch64` builds an arm64-only APK of 58 MB, and `APK=<path> tauri/android-emulator.sh` runs it in the x86_64 emulator through ARM translation. The app bundle no longer carries the language detector's array data (29 MB, Loupe reads only the blob set): 8 MB less download and 29 MB less memory on every platform.
- CI for the standalone app (package 8c step 13, `.github/workflows/standalone.yml`): pull requests that touch the app or `desktop/standalone/` build the bundle, log in and open every page in php-wasm under Node, compare the trimmed ICU data and build the shell.
- The standalone app ships trimmed ICU data (package 8c step 12): `desktop/standalone/scripts/trim-icu.sh` keeps only what the search needs (break rules, transliterators, root/en/de/fr locale data), 30 → 6 MB; 70–100 MB less memory in the Tauri app and a smaller APK, with identical search results (`scripts/icu-check.mjs`).
- The standalone app runs the maintenance schedule (package 8c step 11): retention cleanup, digests and the sentiment backfill run in the app's consumer after all other messages. `SEARCH_REINDEX_DAILY=false` drops the daily full reindex (the index listener and `app:cleanup` keep the index current), and without `OPENROUTER_API_KEY` the schedule has no embedding backfill and digests use the rule-based summary without calling a model.
- Without `OPENROUTER_API_KEY` and full text, new articles are marked enriched right away instead of queueing an enrichment job that could only fail through every AI model, and no embedding jobs are queued. An empty `MERCURE_URL` now drops Mercure updates (`OptionalHub`) instead of failing a request for each; the standalone app uses it (package 8c step 10).
- The standalone Android app fetches feeds and keeps its data across starts (package 8c step 9): reqwest trusts the Mozilla root certificates on Android (the platform verifier needs JNI there), and the scheme handler logs to logcat (tag `standalone`); the emulator check fetches 12 feeds through the proxy and opens signed in after a force stop.
- The standalone app fetches feeds without a server (package 8c step 8): PHP's HTTP requests run over `fetch()` in the web view, and those the web view refuses for CORS go through a proxy in the Tauri scheme handler (reqwest); the worker consumes the fetch schedule and the fetch queue itself, one message at a time between page requests.
- The standalone app keeps its data across starts (package 8c step 7): the SQLite database, the search index, the sessions and the cookies are stored in IndexedDB after each change and restored on boot (`desktop/standalone/web/persist.ts`); the Tauri app opens signed in on the dashboard after a restart.
- Standalone app on PGlite in the web view (package 8c step 6, `?db=pglite`): PHP and PGlite share one Web Worker, the database lives in IndexedDB, and login and articles survive a restart in Chromium and the Tauri app; SQLite stays the default (PGlite needs ~0.3 GB more and up to 2 GB while booting).
- Standalone spike on PGlite (package 8c step 2, `desktop/standalone/pglite/`): the app runs on PostgreSQL in WebAssembly (PGlite with pgvector) inside PHP in WebAssembly (seanmorris php-wasm 8.5 with pdo_pglite) in Node; migrations, login, the dashboard and the vector search work without a change in the application code.
- Standalone app on Android (package 8c step 5): `desktop/standalone/tauri/android.Dockerfile` builds the APK with the Tauri CLI, `tauri/android-emulator.sh` runs it in a headless emulator (KVM) and measures it; login and dashboard work, about 0.5 GB PSS. Android hands custom-scheme handlers no request body, so the shell keeps the bodies of forms, XHR and fetch and passes only an id. Less memory on every platform: the app bundle streams into the virtual file system, and `scripts/stage-tauri.sh` ships only the php-wasm builds the web view runs (WebKitGTK process 1.2 → 0.6 GB).
- Standalone Tauri app (package 8c step 4, `desktop/standalone/tauri/`): the php-wasm shell embedded in a Tauri binary (68 MB), requests relayed by an `app://` scheme handler instead of a service worker; login, dashboard, htmx and page scripts work under WebKitGTK without a server.
- Standalone request bridge (package 8c step 3): a service worker (`desktop/standalone/web/sw.ts`) answers every request of the app from PHP in the shell's worker, and the app runs in an iframe of the shell (`/web/`), so htmx, the page scripts, the fonts and full page loads work without a server.
- Standalone spike (package 8c, `desktop/standalone/`): the whole app runs as PHP 8.5 in WebAssembly (WordPress Playground's php-wasm) on SQLite, in Node and in a browser Web Worker, with no change to the application code; login, dashboard and search work. Measurements and the open points are in `docs/todo/package-8-tauri.md`.
- Alert notifications (package 8b): an alert match is published over Mercure to its owner's topic (`/alerts/{userId}`, `AlertMercurePublisher`), and `assets/ts/alert-notifications.ts` shows it through the Web Notifications API; the account menu has a "Desktop notifications" entry. The desktop shell bridges these to native notifications (`tauri-plugin-notification`, a remote capability limited to `notification:default`) and opens links to other sites in the system browser.
- Experimental desktop shell (`desktop/`, Tauri 2, package 8a): asks once for the server address and shows the server's pages in the system web view; `make desktop-build` builds the Linux bundles in Docker, `.github/workflows/desktop.yml` builds Linux, Windows and macOS on pull requests that touch it.
- `docs/social-preview.png` (1280×640): the image GitHub shows when the repository is linked (set it under Settings → General → Social preview).
- The published image runs on arm64 as well as amd64 (Raspberry Pi, Apple silicon, ARM servers): `publish.yml` builds and smoke tests each platform on a native runner and joins both in one manifest. Pull requests that change the `Dockerfile` build and test both platforms without publishing.
- Feed discovery: "Check feed" in the source form accepts the address of a website and lists the RSS and Atom feeds it links to; when it links to none, common addresses (`/feed`, `/rss`, `/feed.xml`, `/rss.xml`, `/atom.xml`, `/index.xml`) are tried in parallel. "Use this feed" takes one over, checks it and fills an empty website field.
- Keyboard shortcuts beyond the reader: `?` opens a list of all shortcuts (also in the account menu), `/` goes to the search field, `g` then a key goes to Feed, Unread, Saved, Ask, Sources or Pipeline, `b` bookmarks and `v` opens the original of the current article.
- Installable app (PWA): a service worker keeps the pages and articles you open, so they stay readable when the server cannot be reached; a notice marks such a copy, a page never opened shows a "No connection" page, and logging out deletes the copies. The account menu offers "Install app" while the browser allows it; the manifest has shortcuts to Unread, Saved, Ask and Search.

### Fixed

- A rate limit no longer ends the AI failover chain. A model rate-limited upstream is skipped for a minute (or its `Retry-After`) and the next one is tried; the account's free-model quota (`free-models-per-min`/`-per-day`) skips the other free models but still tries `OPENROUTER_PAID_FALLBACK_MODEL`. The cooldowns live in the shared DBAL cache pool, so the enrichment worker, the chat and digests do not spend requests on a known 429, and a chain that is cooling down completely falls back to the rule-based result without a request (package 9 step 1).
- Standalone browser shell: htmx posts that rely on the stateless CSRF check (Mark all read) no longer get 403; the service worker passes the initiator's origin to PHP, which it never saw before (package 8c step 15).
- Standalone app on Android: the page no longer draws under the status bar and the gesture bar; `desktop/standalone/tauri/android/MainActivity.kt` pads the web view by the system insets, which the Android web view does not pass to CSS.
- Scheduled digests run again (#286). `app:process-digests` was in no schedule, and its cron check needed `dragonmantank/cron-expression`, which was not installed; every digest that had run once counted as not due. The maintenance schedule now runs the command every five minutes.
- The forms for new sources and for new and edited alert rules and digests check a CSRF token (#288). Before, a page that a signed-in admin opened could create or change them.
- `/settings` works without `OPENROUTER_API_KEY` (#290). `%env(default::…)%` turned the empty variable into `null` for a string argument and the page answered 500; the key and `NOTIFIER_CHATTER_DSN` are now cast with `string:`.
- "Mark all read" works on large databases and reloads the dashboard (#285). It loaded every unread article as an entity and ran out of memory (16,000 articles in the dev stack); it now marks them with one `INSERT … SELECT`. Afterwards it swapped in page one of the unfiltered feed while the unread counts in the header and on the category chips kept their old values; now the page reloads with its filters.

### Changed

#### Article card, mood control and reader pane (redesign stage 2)
- New article card: source, category and time on top, then the title, a summary of up to three lines and at most three keywords as plain text. A footer shows the tone ("Upbeat +0.6", "Tense −0.7"; only when the tone is clear) and the score ("Score 72", the breakdown on hover), "Read" (or "Source" when there is no full text) and the bookmark, both 44px on touch screens.
- Unread articles have a dot and a bold title; read articles keep their full contrast instead of fading out.
- Reader: about 70 characters a line with paragraph spacing. From 1280px it opens in a reader pane next to the feed with Previous / Next; below, it opens in the card, whose footer with "Close" stays in view while you scroll. Keys: `j` / `k` next and previous article, `o` open, `Esc` close. Opening the reader marks the article as read.
- The sentiment slider moved from the top bar into a "Mood" menu in the feed toolbar: a labelled range from Tense to Upbeat with the current value, what it does ("Moves upbeat articles up and hides tense ones") and "Reset to neutral". The button shows the current mood, so the separate sentiment notice is gone.
- New articles show up as a small "3 new" pill at the top of the feed instead of a full-width banner.
- Phones: the first article starts about 100px higher (mood next to the show segment, "Mark all read" as an icon, the page filter from 640px).

### Fixed (redesign stage 2)
- Sticky elements inside the page content work again (the main area used `overflow-x: hidden`, which made it a scroll container).
- Clicking an article link marked only the link as read, not its card; keywords of a translation were inserted as unescaped HTML.

#### Phones: tab bar and tables as cards (redesign stage 4)
- Below 1024px a tab bar at the bottom replaces the menu button: Feed, Saved, Ask (Chat) and System (Sources) are one tap away, More opens the drawer with every page. Tabs are 48px or taller, the active one is highlighted, and the bar keeps clear of the iPhone home indicator.
- The tables of sources, alert rules, digests, notifications, AI stats, pipelines and the OPML check turn into cards on phones: the name on top, every value with its label in two columns, the actions in a row at the bottom. Nothing has to be scrolled sideways any more. On wider screens they stay tables, and the actions column stays visible at the right edge while a wide table scrolls.
- Sources: the success rate no longer wraps inside its badge ("99.1%", the counts next to it), the last error of a failing source fits in one line on wide screens, and the page buttons wrap instead of running off the screen.
- Buttons in tables and page headers are 44px high on touch screens.

#### Forms for sources, alerts and digests, OPML check (redesign stage 3c)
- The source, alert rule and digest forms are split into sections with the heading and a short explanation on the left and the fields on the right (one column on phones). Every field has help text in readable contrast, inputs are 44px high on touch screens, and new and edit share one template per form.
- Source form: "Check feed" (was "Validate"), explanations for the language, reliability, fetch interval and full-text settings.
- Alert form: the type is a choice between "Every keyword match" and "Matches the AI rates as severe"; the AI and Both types behaved the same and both show as the second. New rules start with keyword matching, as before.
- Digest form: presets (every day 08:00, weekdays 07:00, Mondays 09:00, every 6 hours), the schedule in plain language ("Weekdays at 07:00") with the next three runs while you type, categories as tick boxes. An invalid cron expression is rejected. The digest list shows the sentence above the cron expression.
- OPML import says what is imported (feeds, folders as categories, duplicates) and has a dry run, "Check file", that lists every feed with its category and result and the categories it would create. A feed listed twice in the file is added once. Upload errors replace only the result area instead of nesting the whole page in it.

#### Feed filters, search, settings and notification log (redesign stage 3b)
- The dashboard shows one header line ("16150 unread · 174 today · 18 sources · 0 alerts today · last fetch 1m ago") instead of four stat cards, one row of category chips with unread counts, and one toolbar: a segmented control All / Unread / Bookmarked with a clear pressed state (`aria-current`), the source picker, the page filter and "Mark all read". On narrow screens the chips scroll sideways under a fade edge; touch targets are 44px high below 1024px.
- "Mark all read" asks for confirmation and says that it covers every category and source.
- A filter with no matching articles shows an empty state ("All caught up", "No bookmarked articles here") instead of an empty list; the filters work even when the first page was empty. The page filter keeps working after a filter change.
- Search has one input (the top-bar field is hidden on the search page), category chips that keep the query, a result count with a note when the best 50 are shown, a start hint and an empty state that suggests searching all categories or asking Chat.
- Settings are split into Account (theme, reading language, log out), Reading, AI & privacy (models in use and what is sent to OpenRouter), Notifications and System, with a section menu on wide screens. The six stock colour swatches, unused since stage 1b, are gone.
- The notification log explains why matches are "skipped" when no notifier is configured and links to the settings; times use one format and long titles are cut within their cell.

#### Navigation, top bar and sign-in page (redesign stage 3a)
- The sidebar lists its pages in three groups, Read (Dashboard, Bookmarks, Search, Chat), Automate (Alerts, Digests, Notifications) and System (Sources, Pipeline, AI stats, Settings), with the icon beside the label. Bookmarks and the Pipeline status page have entries of their own; the current page is marked (`aria-current`), also on its sub-pages such as a source form.
- Collapsed, the sidebar becomes a rail with the label under the icon instead of tooltips; the state is applied before the first paint. Below 1024px the same sidebar slides in from the menu button, with 44px rows and the search field on top.
- The top bar shows the pipeline state as status chips (feed health, queued articles, full-text failures of the last 24 hours) linking to the Pipeline page; htmx loads them after the page and refreshes them every minute (`GET /settings/pipelines/status`). They replace the pipeline banner of the dashboard. On narrow screens only the most severe chip is shown.
- Language and colour scheme moved into the account menu; the search field appears once.
- The sign-in page has a layout of its own, without navigation, search or menus.
- A "Skip to content" link leads to the main region.

#### Control Room themes, fonts and app icon (redesign stage 1b)
- Two themes of the chosen redesign (variant B, "Control Room") replace the six stock daisyUI themes: `control-dark` and `control-light` in `tailwind.config.js`, every text colour checked for 4.5:1 contrast on its backgrounds. The colour-scheme menu offers System (default, follows the operating system), Light and Dark; a stored stock theme maps to Light or Dark.
- IBM Plex Sans and Mono are served from `assets/fonts` (latin subset, SIL Open Font License).
- Favicon (SVG and ICO), Apple touch icon, web manifest and `theme-color`; `/favicon.ico` no longer returns 404.
- The pipeline status and the sentiment notice on the dashboard are readable in both themes (they were 1.6:1 and 1.25:1 in the dark theme); the unused `skyblue` body background is gone.

#### Self-hosted stylesheet (redesign stage 1a)
- Tailwind CSS 3.4 and daisyUI 4.12 are built from `tailwind.config.js` into `assets/styles/tailwind.css` (`make css-build`, `make css-watch`, `make assets`) instead of loading the Tailwind Play CDN and the daisyUI stylesheet from jsDelivr. The pages look the same; they no longer request anything from a third-party host, and they no longer compile CSS in the browser.
- The import map and its stylesheets moved into `<head>`, so the page never renders unstyled; the module scripts are deferred as before.
- The production image builds the stylesheet in its asset stage; CI builds it before the E2E tests.
- E2E tests wait until the login has finished before they open their page, and the category filter test waits for the htmx request; a request sent too early was overtaken by the redirect after the login.

### Added

#### Scheduled embedding and sentiment backfills (#253)
- The maintenance schedule runs `app:embed-articles --limit=10 --max-queue-depth=10` and `app:backfill-sentiment --limit=100 --max-queue-depth=100` every two minutes, so old articles get vectors of the configured model and sentiment scores as a trickle (on the free embedding model about 300 articles an hour).
- `--max-queue-depth=N` on both commands: dispatch only up to N messages in the background queue. Both commands mark the articles they queue (`article.embedding_requested_at`, `article.sentiment_requested_at`), so no article is queued twice; an embedding is retried after an hour at the earliest, a sentiment job is queued once. `app:embed-articles` dispatches nothing while the embedding model is paused.
- Embedding and sentiment jobs moved to a transport of their own, `async_background`, consumed by the enrichment worker before `async_enrich`. They no longer count towards the enrichment queue depth, which switched enrichment to the paid model when a backfill ran.
- The Pipeline Status page shows the background queue and how many unscored articles still wait for the sentiment backfill.
- `EmbeddingBreaker` keeps its state in PostgreSQL (`shared_state.cache`), so the backfill in the `worker` container sees a pause tripped in the enrichment worker.

#### First-run account (#270)
- `app:create-admin [email]` creates the account a new installation signs in with. It asks for the password twice, or reads it with `--password-stdin`; at least 12 characters, no default. `--reset-password` replaces a forgotten password.
- `app:seed-data` fetches the sources it creates right away, so a new installation shows articles within a minute instead of after the next worker restart.

#### Production smoke test (#266)
- `tests/smoke/production.sh` starts the production image in a Compose project of its own with the settings of a new installation and checks health, the login page, every asset of the import map, a login, the Mercure hub, the workers and their log output
- `make prod-build` and `make prod-smoke`; CI runs the smoke test on every pull request, the publish workflow before it pushes an image

#### Configurable Display Settings (#142)
- `Setting` entity with key-value storage for runtime configuration overrides
- `SettingsService` with hybrid architecture: DB overrides take precedence over env var defaults
- Editable settings form on `/settings` page with htmx inline save feedback
- Override indicators (badge showing "overridden" vs "default" per setting)
- Configurable: display languages, fetch interval, article retention, log retention
- Consumers (`ArticleTranslationService`, `FetchScheduleProvider`, `CleanupCommand`) now read from `SettingsServiceInterface` — changes take effect immediately without container restart
- CSRF-protected save endpoint

#### Source Health History (#141)
- `lastErrorAt`, `successCount`, `failureCount` fields on Source entity for fetch history tracking
- Success rate display on sources page (e.g. "95% (19/20)") with color-coded badges
- Expandable error detail per source showing last error message and timestamp
- `recordSuccess()` and `recordFailure()` now track rolling counters

#### Per-Source Reliability Weight (#78)
- `reliabilityWeight` (float, 0.0-1.0) field on Source entity — configurable trust level per source
- Affects article scoring via `ScoringService` — score = `healthMultiplier * reliabilityWeight`
- Default weight 0.7 when not configured (null)
- Editable via source create/edit forms with validation
- Displayed in sources table

#### Alert Rule Toggle (#98)
- htmx-powered enable/disable toggle button on alert rules list page
- No page reload required — inline badge swap on click
- CSRF-protected POST endpoint at `/alerts/{id}/toggle`

#### Notification Log Filters (#101)
- Filter dropdowns for alert rule and delivery status on notification log page
- htmx-powered filtering with URL push state
- `findRecent()` repository method now accepts optional `alertRuleId` and `status` parameters

#### AI Stats: Active Model and Blocked Models (#103)
- Dashboard cards showing primary model, paid fallback model, and blocked models list
- Blocked models displayed as red badges for quick visibility

### Changed
- Product docs follow the competitor analysis of 2026-12-01 (`docs/research/competitor-analysis-2026-12.md`, now in the repository): `PITCH.md` drops the claim of being the only self-hosted aggregator with free AI, compares against current projects (NewsBlur, Oksskolten) with corrected cells for Inoreader, Feedly and FreshRSS, names the gaps, adds the chat assistant, and updates the test and status numbers. The product-owner agent works with the analysis's five personas and its ranked shortlist.
- `app:seed-data` no longer creates an account (#270). `--with-demo-user` creates `ADMIN_EMAIL` with the password `demo` for development; the production environment refuses it. Digest configs go to the first existing account and are skipped when there is none.
  - **Upgrade note:** `ADMIN_PASSWORD_HASH` and `ADMIN_PASSWORD` are gone; no code read the hash, and the seed password was always `demo` unless `ADMIN_PASSWORD` was set. An installation that still signs in with `demo` should set a new password: `bin/console app:create-admin --reset-password`.
- PHP 8.5 and a pinned base image (#267): the image is built from `dunglas/frankenphp:1.14-php8.5` instead of the floating `1-php8.4`, so a rebuild no longer changes the FrankenPHP, Caddy or Mercure hub version; Dependabot proposes the next one. `composer.json` requires PHP 8.5; PHPStan and Rector target it.
  - **Upgrade note:** pull or rebuild the image (`docker compose pull` or `make build`). Running the code outside the image needs PHP 8.5.
- `symfony/ai-*` 0.6 → 0.15 (#258): streaming chat reads typed `TextDelta` chunks, the chat agent gets its toolbox directly (the tool loop moved into `Agent`, `AgentProcessor` is gone), chat history reads assistant text with `asText()`, and `ModelFailoverPlatform` accepts a `Model` object as well as a model name. Tests use `MockPlatformFactory` instead of the removed `InMemoryPlatform`. No config or data migration; conversations stored before the upgrade still load.
- Mercure protocol 1.0 (#256): the hub no longer runs in 0.x compatibility mode. The Caddyfile declares a trusted `issuer` block, the app signs RFC 9068 access tokens (`iss`, `sub`, `client_id`, `aud`), and the browser subscribes with `match=` instead of `topic=`.
  - **Upgrade note:** restart the web container and all workers together. A worker still running the old code signs 0.x tokens, which the hub now rejects until that worker restarts.
  - A custom Caddyfile must replace `publisher_jwt`/`subscriber_jwt` and `protocol_version_compatibility` with the `issuer` block from `frankenphp/Caddyfile`.

#### Keyword Tag Quality Filter (#140)
- New `KeywordFilterService` removes short tokens (< 3 chars), common stop words (EN/DE), and limits to 5 keywords max
- Applied to AI combined enrichment, AI keyword extraction, and rule-based keyword extraction
- Stop words: the, a, an, in, on, at, for, and, or, but, with, der, die, das, von, und, fur, ist, ein, eine, wer, wie, was, zu

#### Typed Rate Limit Exception (#155)
- Replaced `str_contains($e->getMessage(), 'Rate limit')` with `RateLimitExceededException` catch in `ModelFailoverPlatform`
- Uses Symfony AI Platform's typed exception instead of fragile string matching

#### Health Check Endpoint
- GET `/health` endpoint for container orchestration — returns 200 `{"status":"ok"}` when database is reachable, 503 with error message otherwise (#153)
- No authentication required — added to public access firewall

#### Test Notification from Settings Page (#102)
- "Send Test Notification" button on the settings page (htmx-powered, inline success/failure feedback)
- Handles missing transport (`null://null` or empty DSN) with a warning badge
- CSRF-protected POST endpoint at `/settings/test-notification`

#### OPML Import and Export
- Export all sources as OPML 2.0 XML via `GET /sources/export.opml` with `Content-Disposition: attachment` (#77)
- Import OPML files via `GET/POST /sources/import` with file upload form and htmx inline results
- Sources grouped by category in export; categories auto-created on import when not found
- Duplicate detection: sources with matching feed URLs are skipped during import
- Export/Import links added to the sources index page

### Changed

#### Article Entity Domain Behavior (#154)
- `setEnrichmentStatus()` now enforces valid state transitions: null -> Pending -> Complete
- `setScore()` validates the 0.0-1.0 range, throws `\InvalidArgumentException` on out-of-range values
- New `resetEnrichmentStatus()` method for re-enrichment workflows (backfill commands)
- Extracted `AiTextCleanupServiceInterface` from concrete `AiTextCleanupService` — all 4 consumer services now depend on the interface

#### Dynamic Paid Model Usage During High Pipeline Load
- Queue-aware model routing in `ModelFailoverPlatform` — automatically skips free models when enrichment queue is deep (#157)
- Three routing modes: normal (queue < 20), accelerated (queue 20-49: primary free then paid), skip-free (queue >= 50: paid only)
- New `QueueDepthService` queries messenger_messages table for real-time enrich queue depth
- New env vars: `QUEUE_ACCELERATE_THRESHOLD` (default 20), `QUEUE_SKIP_FREE_THRESHOLD` (default 50)
- Fully backward compatible — when no paid model configured or queue service unavailable, behavior unchanged

#### Full-Text Article Fetch (Readability)
- Three-phase enrichment pipeline: Phase 1 (sync rule-based) -> Phase 1.5 (async full-text fetch) -> Phase 2 (async AI enrichment) (#151)
- `FetchFullTextHandler` fetches full article content from source websites using fivefilters/readability.php
- Per-domain rate limiting via Symfony RateLimiter (sliding window, configurable)
- HTML sanitization of extracted content via symfony/html-sanitizer
- Per-source `fullTextEnabled` toggle on create/edit forms
- Feed content auto-detection: "Full content detected" indicator when feed already provides full articles
- Dedicated `async_fulltext` Messenger transport with fulltext-worker container
- New env vars: `FULL_TEXT_FETCH_ENABLED`, `FULL_TEXT_FETCH_TIMEOUT`, `FULL_TEXT_RATE_LIMIT_REQUESTS`, `FULL_TEXT_RATE_LIMIT_INTERVAL`
- Failed full-text fetch never blocks the pipeline — always dispatches enrichment

#### Feed URL Validation
- Validate feed URL before saving — htmx-powered "Validate" button on create/edit source forms fetches and parses the feed, showing title, item count, and detected language inline (#97)
- Language auto-detection from feed content — checks RSS `<language>`, Atom `xml:lang`, `dc:language`, and character heuristic fallback (German/French/Spanish) (#97)
- Auto-fill language field when validation detects a language and the field is empty (#97)

### Fixed
- Full-text extraction failed for almost every article of some sources (#273):
  - On sites that build pages from custom elements (Angular components such as `<app-article>`, e.g. Handelsblatt), the HTML sanitizer dropped the whole article together with these unknown elements. The extractor now turns custom elements into `<div>`s before sanitizing. The sanitizer also cut Readability's output off at 20,000 bytes; the limit is now 1,000,000 bytes, and `script`, `style`, `iframe`, `object`, `embed` and `form` are dropped with their content instead of keeping their text.
  - Sources behind bot protection or a paywall (MarketWatch HTTP 401, Kicker HTTP 403, Le Monde HTTP 402) were requested for every new article. After 10 failed full-text fetches in a row, full text now switches off for the source (new columns `source.full_text_failure_streak`, `source.full_text_disabled_at`). The sources page shows "off (failing)", the edit form says when and why, and ticking "Full-text fetch" again gives the source a new chance.
  - The dashboard banner counted every failed fetch since installation. It now counts the articles of the last 24 hours and links to the sources page.
- New, disabled and deleted sources and changed fetch intervals reached the fetch schedule only when the worker restarted, up to an hour later (#274). The schedule now sends one message a minute that queues a fetch for every enabled source whose interval has passed since its last fetch, failure or queued fetch (new column `source.fetch_requested_at`). A source created on the sources page or imported from OPML is fetched right away, and the default interval on the settings page now takes effect within a minute.
- The production image and the documented production start did not work (#266):
  - The image contained no compiled TypeScript (`assets/js/` is build output, and the production build had no step for it), so every import of `assets/app.js` failed in the browser and no script ran — no htmx, no live updates, no theme switch. A build stage now compiles it.
  - `.env.local` never reached the containers: Compose only reads `.env`, and the image has no `.env.local`. `compose.prod.yaml` now passes the settings file to every application container (`env_file`) and always sets `APP_ENV=prod`.
  - Without `CADDY_MERCURE_JWT_SECRET` the web server restarted in a loop; the stack now refuses to start and names the missing secret (`APP_SECRET` likewise). The variable is in `.env.example`.
  - The web healthcheck used `curl`, which the production image does not have.
  - On a new installation the three workers created the queue table at the same moment and one of them crashed. The web container now creates it (`messenger:setup-transports`), and workers start once the web container is healthy.
  - The image name is configurable (`APP_IMAGE`), so the published image can be used without retagging; `compose.yaml` no longer needs `docker/postgres/init.sql` from the repository (moved to the development override).
  - `.dockerignore` excludes development tooling (`.claude/`, `node_modules/`, `.playwright-mcp`, …); a dangling `.playwright-mcp` symlink broke local builds.
  - **Upgrade**: add `CADDY_MERCURE_JWT_SECRET` to your settings file, start with `COMPOSE_FILE=compose.yaml:compose.prod.yaml COMPOSE_ENV_FILES=.env.local docker compose up -d` (see README). Development: rebuild the image (`make build`) for the new entrypoint.
- Development stack started without `--env-file .env.local` ran the enrichment worker without the OpenRouter key (#260):
  - The development workers no longer receive application settings (`OPENROUTER_*`, `FULL_TEXT_*`) from Compose; Symfony Dotenv reads them from `.env` and `.env.local`. Compose passed `OPENROUTER_API_KEY=""`, which wins over Dotenv, so every article was enriched by rules only, without any error.
  - The worker that consumes the enrichment queue logs one warning at start when the key is empty.
  - Workers no longer inherit the web server healthcheck of the image (they always reported unhealthy, so `docker compose up --wait`, `make up` and the weekly security workflow failed).
  - The web healthcheck now reaches the application: `http://localhost/health` answered with a redirect to HTTPS, which `curl -f` accepts.
- Article embeddings and semantic search were dead because OpenRouter renamed its free embedding models (#247):
  - One embedding model, configured with `OPENROUTER_EMBEDDING_MODEL` (default `nvidia/nemotron-3.5-embed-1b:free`, 2048 dimensions). The hard-coded list with a second model is gone: vectors of different models are not comparable, so a fallback model would have corrupted the search.
  - The model is stored per article (`article.embedding_model`, migration `Version20261201210000`; existing vectors are labelled with the old model). Semantic search only compares vectors of the configured model.
  - `app:embed-articles` now also re-embeds articles whose vector comes from another model, newest first. The pipeline page shows the model and how many vectors are outdated.
  - After 5 consecutive failures the model is paused for 15 minutes instead of being requested for every article; a vector with the wrong number of dimensions counts as a failure.
  - **Upgrade**: run the migration, then `app:embed-articles` (repeat until nothing is left; `--limit 0` dispatches up to 10,000 jobs at once and competes with enrichment for the same queue).
- Agent chat (`POST /chat/message`) failed for every model that answered with a tool call (#259):
  - `ModelFailoverPlatform` forced the answer to be text, so a correct tool call counted as a failure and the whole model chain was burned. It now accepts any result type.
  - Models that take tools but cannot produce text (`supported_parameters` without `max_tokens`, e.g. `scaledown/toolcall:free`) are no longer discovered as chat models. Such a model led the chain, answered the streaming chat with a 400 on every request and kept the agent searching forever.
  - The agent stops after 5 tool rounds, and the endpoint gets the same 120-second limit as the streaming endpoint.
- Real-time updates never reached the browser (#246):
  - The workers published to `https://php/.well-known/mercure`, but the hub has no certificate for that name, so every publish failed with "Failed to send an update". New-article banners and in-place card updates only appeared after a reload. All workers now use `http://php/.well-known/mercure`, the address the web container already used; the `.env` default changed accordingly.
  - In production the `worker` and `fulltext-worker` services did not receive `MERCURE_JWT_SECRET`, so with a custom secret the hub would have rejected their updates. Every worker now gets the hub address and secret of the `php` service, in development and production.
  - `MERCURE_PUBLIC_URL` now defaults to the path `/.well-known/mercure`, which the browser resolves against the page origin. The old default was built from `SERVER_NAME` and `HTTPS_PORT` and broke when `SERVER_NAME` listed several names or the app was opened under another host name.
  - A compose regression test and an integration test that publishes to the real hub now fail when a service cannot publish.
- Scheduled work silently never ran (#250):
  - No worker consumed the `maintenance` schedule, and the production worker did not consume the `fetch` schedule either. The `worker` service now consumes `scheduler_fetch` and `scheduler_maintenance` in both compose files
  - The workers restart every hour and the schedules counted their intervals from process start, so anything with an interval of an hour or more never came due: sources with the default 60-minute interval were never fetched, and the daily tasks would not have run even with a consumer. Both schedules now keep their state in PostgreSQL (new `cache_items` table) and run a task once after downtime instead of once per missed interval
  - `app:cleanup` failed on the foreign keys from read states, notification logs and bookmarks as soon as an expired article had any of them. It now deletes in batches, removes the dependent read states and notification logs first, keeps bookmarked articles regardless of age, and removes deleted articles from the search index
  - **Upgrade note:** the first cleanup, one day after the worker starts, deletes every article older than `RETENTION_ARTICLES` (default 90 days). Raise the retention on the Settings page first to keep them; the form now accepts up to 3650 days
  - The embedding and sentiment backfills are no longer part of the maintenance schedule. They never ran, and at 500 jobs every 10 minutes they would flood the enrichment queue and push enrichment past the free-model thresholds
- Integration tests died with "Premature end of PHP process" whenever the first index write of a run hit an empty test index: Loupe then builds its dictionary cache, which needs more than PHP's default 128 MB. PHPUnit now runs with `memory_limit=512M`
- New articles were not searchable until the web container restarted (#249): the workers wrote to a private search index. All workers now mount the `loupe_data` volume, in the development and the production compose file
- Production image: the search index volume was owned by root and not writable for `www-data`, so nothing could be indexed. The image now ships `/app/var/loupe` owned by `www-data`; existing empty volumes pick this up
- Workers run with an explicit PHP `memory_limit=512M` and stop gracefully at 256 MB. The enrichment worker's `--memory-limit=256M` was above PHP's own 128 MB limit and never took effect
- Full search reindex ran out of memory at the default 128 MB limit and delayed container start (#248): articles are indexed in batches through the SEAL bulk API (an up-to-date index of 16,600 articles is checked in about 10 s instead of 34 s; a build from an empty index takes 437 s instead of 636 s), the batched article query is ordered by id, and the reindex at container start runs in the background with a 512 MB limit so the web server no longer waits for it
- Full-text search returns no results after container rebuild — search index now rebuilds on container startup via entrypoint (#133)

### Added

#### Translation Backfill
- `app:backfill-translations` command — dispatches re-enrichment for legacy articles missing translations (#146)

#### Bookmarks
- Article bookmark / save for later — toggle bookmark via htmx button on article cards, filter dashboard to show bookmarked articles only, persisted per-user with unique constraint (#134)

#### Digest Improvements
- Digest failure diagnosis and retry — failed/skipped digest logs show "Retry" htmx button to re-trigger generation, plus status filter dropdown (All/Success/Failed) on digest history (#136)

#### Privacy
- Strip UTM and tracking query parameters (`utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term`, `fbclid`, `gclid`, `mc_cid`, `mc_eid`) from article URLs before storage (#138)

#### Article Card Enhancements
- Reading time estimate on article cards — "3 min read" based on `ceil(wordCount / 200)`, gracefully hidden when no content text (#135)
- Score explanation tooltip on score badge — DaisyUI tooltip showing Recency/Category/Source/Enrichment sub-score percentages (#137)
- Unread count badges on category tabs — per-category and total unread counts displayed on dashboard tabs for logged-in users (#139)

#### Post-Release Features
- Fetch All button on sources page — dispatches FetchSourceMessage for all enabled sources via htmx, shows "Queued N sources" badge (#129)
- Dashboard source filter — dropdown to filter articles by source, works alongside category and unread filters with htmx no-reload interaction (#130)
- Per-source fetch interval — optional override (5-1440 minutes) per source; falls back to category interval then global default; shown in sources table (#96)
- Manual per-source fetch trigger — htmx "Fetch" button on sources table dispatches FetchSourceMessage with CSRF protection (#76)
- Paid model overflow — `OPENROUTER_PAID_FALLBACK_MODEL` env var appends a low-cost paid model to the failover chain as last resort before rule-based (#115)
- htmx enhancements across dashboard and CRUD pages — no-reload category tabs, unread toggle, Mark All Read, live search, inline delete with confirmation, digest Run Now (#122)
- Dashboard stats row: added Alerts Today count and Last Fetch relative timestamp (#75)
- Async two-phase enrichment — Phase 1 (sync) applies rule-based categorization/summarization/keywords/scoring, Phase 2 (async via `async_enrich` transport) runs full AI enrichment + translation; articles appear instantly and upgrade in-place (#114)
- Mercure real-time updates — SSE push via built-in FrankenPHP/Caddy Mercure hub; "new articles" banner on dashboard, in-place article card updates when AI enrichment completes (#119)
- htmx integration — replaced custom infinite scroll TypeScript with declarative `hx-trigger="revealed"` pagination; htmx SSE extension available for future use
- Dedicated enrichment worker (`enrichment-worker` service) with 256M memory for AI responses
- `RuleBasedEnrichmentService` — lightweight Phase 1 enrichment calling only rule-based implementations
- `EnrichArticleMessage` + `EnrichArticleHandler` — async AI enrichment with idempotency guard
- `MercurePublisherService` — publishes article creation and enrichment completion events, with `NullMercurePublisherService` fallback
- Batch AI prompts — combine categorize+summarize+keywords into one call, batch translation per language; reduces AI calls from 9 to 3 per article (#113, #117)
- Edit existing feed sources — fix URLs, rename, change category without deleting (#72)
- Digest configuration CRUD — create, edit, and delete digest configs from the UI (#93)
- Manual digest trigger — "Run Now" button dispatches on-demand digest generation (#99)
- View digest history content — read past digest summaries and included article titles (#100)
- Alert matches always logged regardless of notification transport — `DeliveryStatus` enum (sent/skipped/failed), colored badges in notification log UI, `CleanupCommand` now purges old notification and digest logs (#37)
- Multi-language translation with EN/DE/FR language selector — articles translated to all configured display languages, client-side dropdown to switch, translations stored as JSON on article (#36)
- Keyword extraction from articles — AI extracts key entities (people, orgs, places), displayed as badges, searchable (#21)
- Inline search-as-you-type filter on dashboard — client-side article filtering with debounce (#22)
- Article translation by source language — auto-translates German (and other) titles/summaries to English, preserves originals (#23)
- Alert rule fixtures — YAML-based alert strategies loadable via `app:load-alert-rules` command with `--dry-run` and `--purge` (#25)
- Auto-reindex search on article persist/update via Doctrine event listener (#29)
- Maintenance scheduler — daily `app:search-reindex` + `app:cleanup` via `#[AsSchedule('maintenance')]`
- Source and alert rule CRUD forms in the UI
- CSRF protection on mark-all-read and delete forms
- Search bar visible on all screen sizes (mobile hamburger menu + medium+ navbar)

### Fixed
- Auth switched from in-memory provider to entity provider — fixes mark-as-read, dashboard read state
- Dashboard sort by publishedAt (not fetchedAt) to match displayed timestamps
- Worker now consumes `scheduler_fetch` transport for automatic periodic feed fetching
- TypeScript modules (theme toggle, timeago, mark-as-read) now loaded via app.js imports
- CI builds TypeScript assets before functional tests
- Untracked auto-generated `config/reference.php`

#### Infrastructure & Scaffolding
- Project scaffolding with dunglas/symfony-docker (FrankenPHP + Caddy)
- Docker Compose setup with PostgreSQL 17, PgBouncer (transaction pooling), and Messenger worker
- Production compose override (`compose.prod.yaml`) with GHCR image reference
- Dockerfile with multi-stage build: `frankenphp_dev` (Bun + Xdebug) and `frankenphp_prod`
- Ports: 8443 (HTTPS) / 8180 (HTTP) — avoids conflicts with other homeserver services

#### Code Quality Tooling
- PHPStan 2.1.x — level max, 10 extensions, bleeding edge mode, zero errors
- ECS 13.0.x — PSR-12 + common + strict + cleanCode rulesets
- Rector 2.4.x — PHP 8.4, Symfony 8, Doctrine, PHPUnit upgrade sets
- Infection 0.32.x — mutation testing, 80% MSI / 90% covered MSI thresholds (unit suite only)
- PHPAt 0.12.x — architecture tests via PHPStan extension
- PHPUnit 13.1.x — unit + integration + functional suites, random order, Xdebug path coverage
- Symfony Panther — browser-based E2E tests
- Custom git hooks: pre-commit (ECS + PHPStan + Rector + rebase guard), commit-msg (Conventional Commits)

#### Domain Model
- **Article** domain: `Article` entity with URL, fingerprint, score, enrichment method/model tracking; `DeduplicationService`, `ScoringService`
- **Source** domain: `Source` entity with health tracking (error_count, last_error, health_status enum); auto-disable after 5 consecutive failures; `FeedFetcherService` (laminas/laminas-feed), `FeedParserService`, `FetchScheduleProvider`
- **Enrichment** domain: `RuleBasedCategorizationService`, `RuleBasedSummarizationService`; AI decorator services (`AiCategorizationService`, `AiSummarizationService`); `AiQualityGateService` (confidence >= 0.7 + structure validation); `EnrichmentResult` DTO carrying value + method + modelUsed
- **Notification** domain: `AlertRule` entity (keyword/ai/both types, user_id FK); `ArticleMatcherService`, `AiAlertEvaluationService`, `NotificationDispatchService`; `NotificationLog`
- **Digest** domain: `DigestConfig` entity (cron expression, category filters, user_id FK); `DigestGeneratorService`, `DigestSummaryService`; `DigestLog`; `app:process-digests` command (runs every 5 min)
- **User** domain: `User` entity (email + password_hash); `UserArticleRead` join entity (per-user read state, no `read_at` on Article)
- **Shared/AI**: `ModelFailoverPlatform` (PlatformInterface decorator, chain: openrouter/free → minimax → glm → gpt-oss → qwen → nemotron); `ModelDiscoveryService` with circuit breaker (3 failures → 24h fallback to DB list); `ModelQualityTracker`
- **Shared/Search**: SEAL + Loupe full-text search (SQLite-based, zero infrastructure); article index synced on persist/update
- **Shared/Entity**: `Category` entity (name, slug, weight, color, fetchIntervalMinutes)
- Cross-domain typed collections and DTOs replacing untyped arrays at all service boundaries

#### AI Integration
- OpenRouter integration via Symfony AI Bundle 0.6.0 (Generic Platform, OpenAI-compatible)
- `openrouter/free` as primary model (auto-routes to best available free model)
- `ModelFailoverPlatform`: named fallback chain for resilience when free tier is unavailable
- Keyword-first alert matching: AI called only on keyword hits (~10-20 calls/day vs ~250)
- `OPENROUTER_BLOCKED_MODELS` env var for manual model blocking
- `app:ai-stats` console command for model quality visibility
- `app:ai-smoke-test` command for quick verification

#### Frontend
- Twig templates with DaisyUI 4.x (CDN, version-pinned)
- TypeScript modules via Bun + AssetMapper (no Node/npm/Webpack): timeago, infinite-scroll, theme-toggle, mark-as-read
- Dark/light theme toggle with localStorage persistence
- Infinite scroll on article feed
- Relative timestamps with `Intl.DateTimeFormat` browser-local display (UTC stored, local displayed)
- `NavigationExtension` Twig global (`nav.activeRoute`, `nav.searchQuery`) — no direct request access in templates
- Full-text search UI with SEAL + Loupe backend
- All forms use Symfony Form component (CSRF protection built-in)

#### Operations
- `app:cleanup` — data retention (configurable via `ARTICLE_RETENTION_DAYS` / `LOG_RETENTION_DAYS`, defaults: 90/30 days)
- `app:check-sources` — manual source health check
- `app:search-reindex` — rebuild Loupe full-text index
- PostgreSQL backup/restore Makefile targets
- Ember v1.0.1 (Docker container) for Caddy/FrankenPHP metrics dashboard

#### CI/CD & Open-Source Readiness
- GitHub Actions CI workflow (`ci.yml`): parallel quality jobs (ECS, PHPStan, Rector) + sequential test jobs (unit, integration, functional); all run inside Docker Compose
- Scheduled security pipeline (`security.yml`): weekly `composer audit` + Symfony security check
- Dependabot (`dependabot.yml`): Composer (weekly), Docker (weekly), GitHub Actions (monthly); minor/patch grouped
- GHCR publishing workflow (`publish.yml`): builds `frankenphp_prod` image on version tags, pushes to `ghcr.io/tony-stark-eth/news-aggregator`
- MIT license, CONTRIBUTING.md, SECURITY.md, `.env.example`, GitHub issue/PR templates
- Mermaid architecture and article lifecycle diagrams in `docs/`

### Architecture Decisions
- DDD bounded contexts: Article, Source, Enrichment, Notification, Digest, User, Shared
- Interface-first: all service boundaries defined by interface, concrete implementations wired via DI
- Multi-user-ready entity design: `user_id` FKs on `AlertRule`, `DigestConfig`, `UserArticleRead` from the start
- No YAML Symfony config — PHP format only
- `symfony/clock` (PSR-20 ClockInterface) — no `DateTime`, `time()`, `date()`, `strtotime()`
- UTC storage, browser-local display for all timestamps
- Doctrine Messenger transport for async jobs (no Redis dependency)
- PgBouncer: transaction pooling for web, direct connection for Messenger worker
