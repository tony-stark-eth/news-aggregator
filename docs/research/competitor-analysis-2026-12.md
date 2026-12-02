# Competitor analysis: what to build next

Research date: 2026-12-01. GitHub star counts, last-push dates and release tags were read from the GitHub API on that day. Feature claims come from each project's README or official site unless marked otherwise. Anything I could not confirm is collected in [section 8](#8-not-verified).

Effort ratings (S/M/L) are my own estimates for this stack (Symfony 8, Twig + htmx + DaisyUI, Messenger, PostgreSQL/pgvector), not measured.

---

## 1. Summary

- **The market has moved since PITCH.md was written.** "The only self-hosted aggregator with free AI enrichment" no longer holds. At least eight open-source projects now ship AI summaries, translation or chat (Oksskolten, zenfeed, Glean, feeds.fun, MrRSS, Krss, self-hosted NewsBlur, FreshRSS extensions). Several claims in the PITCH comparison table are also out of date (see [section 7](#7-pitchmd-claims-that-no-longer-hold)).
- **What is still unique here:** always-on enrichment with a rule-based fallback, context-prompt alerts, the sentiment slider, explainable scoring and the model failover and quality tracking. I found no other product with a sentiment control or with a rule-based fallback for every AI feature.
- **The biggest adoption blockers are not AI features.** They are a hard-wired cloud LLM provider (no Ollama or other OpenAI-compatible endpoint), no mobile story (no PWA, no client sync API), no keyboard navigation, no negative filters, and an install that is heavier than the single-binary competition.
- **The cheapest route to users is to be complementary, not a replacement.** Most self-hosters already run FreshRSS or Miniflux with a native client. Outgoing feeds and a Google Reader-compatible API let them put this project in front of what they already use.
- **The strongest AI differentiator to build is story clustering with coverage comparison**, feeding a finite daily briefing. Kagi News proved the demand (942 points on HN); nobody offers it self-hosted over the user's own feeds in a working state (Meridian is dormant).

---

## 2. What the project has today (verified in the repo)

Read from `PITCH.md`, `README.md`, `CHANGELOG.md`, the route list and a grep over `src/`, `templates/`, `assets/`, `config/`.

**Exists:** AI and rule-based categorisation, summaries, keywords, sentiment, translation; alert rules (keyword, AI, hybrid) with Notifier transports; digests; RAG chat with pgvector; full-text fetch (Readability); full-text search; Mercure live updates; bookmarks; per-user read state; **OPML import and export**; feed URL validation with preview; source health; dark/light theme toggle; infinite-scroll pagination; mobile-responsive layout; settings UI; `/health`.

**Not found in the repo:**

| Gap | Evidence in the repo |
|---|---|
| Client sync API (Fever, Google Reader) or any REST API or API tokens | No matching routes or code; only `/api/settings/sentiment` |
| Keyboard shortcuts for the article list | `keydown` handlers exist only for the chat input and the source filter |
| PWA (manifest, service worker) | No manifest or service worker in `templates/`, `assets/`, `public/` |
| Feed auto-discovery from a site URL | `/sources/validate-url` validates a feed URL; no `<link rel="alternate">` lookup found |
| Mute or block rules | Alert rules only notify; nothing hides articles |
| User-managed categories or tags | `Category` entity has no CRUD controller; five seeded categories |
| Multi-user UI, OIDC, proxy auth | Admin comes from env vars; README says "single-user auth, multi-user ready architecture" |
| Send-to integrations, webhooks | None |
| Outgoing RSS/Atom/JSON feeds | None |
| Podcast enclosures, YouTube handling | None |
| Local or alternative LLM provider | `config/packages/ai.php` configures only `openrouter`; 17 files in `src/` reference OpenRouter; `EmbeddingService` posts to a hard-coded `https://openrouter.ai/api/v1/embeddings` |
| MCP server | None |
| Story clusters | `DeduplicationService` and `AiDeduplicationService` drop duplicates; no cluster view |
| Multi-arch image | `.github/workflows/publish.yml` uses a plain `docker build` and push, with no `platforms:` or QEMU step |

Deployment footprint: `compose.yaml` defines six services (`php`, `database`, `pgbouncer`, `worker`, `enrichment-worker`, `fulltext-worker`).

Open issues: #230 (native Android and Windows clients via Perry), #112 (throughput research), #71 (product-owner feature exploration).

---

## 3. Competitors

### 3.1 Popularity snapshot

GitHub API, 2026-12-01.

| Project | Stars | Last push | Latest release | Licence | Stack |
|---|---:|---|---|---|---|
| [TrendRadar](https://github.com/sansan0/TrendRadar) | 64,009 | 2026-11-29 | v6.12.0 (per README) | GPL-3.0 | TypeScript |
| [RSSHub](https://github.com/DIYgod/RSSHub) | 47,479 | 2026-12-01 | — | AGPL-3.0 | TypeScript |
| [Folo](https://github.com/RSSNext/Folo) | 39,400 | 2026-12-01 | desktop/v1.18.0 (2026-11-15) | AGPL-3.0 | TypeScript |
| [Glance](https://github.com/glanceapp/glance) | 38,449 | 2026-11-29 | v0.8.8 (2026-11-07) | AGPL-3.0 | Go |
| [Karakeep](https://github.com/karakeep-app/karakeep) (adjacent) | 30,980 | 2026-11-29 | — | AGPL-3.0 | TypeScript |
| [newsnow](https://github.com/ourongxing/newsnow) | 22,631 | 2026-11-27 | — | MIT | TypeScript |
| [FreshRSS](https://github.com/FreshRSS/FreshRSS) | 16,715 | 2026-12-01 | 1.31.0 (2026-11-23) | AGPL-3.0 | PHP |
| [wallabag](https://github.com/wallabag/wallabag) (adjacent) | 13,076 | 2026-12-01 | — | MIT | PHP |
| [NetNewsWire](https://github.com/Ranchero-Software/NetNewsWire) (client) | 10,591 | 2026-11-29 | — | MIT | Swift |
| [Miniflux](https://github.com/miniflux/v2) | 9,994 | 2026-11-29 | 2.3.6 (2026-11-29) | Apache-2.0 | Go |
| [RSS-Bridge](https://github.com/RSS-Bridge/rss-bridge) | 9,386 | 2026-12-01 | — | Unlicense | PHP |
| [NewsBlur](https://github.com/samuelclay/NewsBlur) | 7,708 | 2026-12-01 | — | MIT | Python |
| [stringer](https://github.com/stringer-rss/stringer) | 4,126 | 2026-12-01 | — | MIT | Ruby |
| [yarr](https://github.com/nkanaev/yarr) | 4,112 | 2026-11-22 | v2.9 (2026-09-07) | MIT | Go |
| [Feedbin](https://github.com/feedbin/feedbin) | 3,789 | 2026-12-01 | — | MIT | Ruby |
| [CommaFeed](https://github.com/Athou/commafeed) | 3,658 | 2026-12-01 | 7.6.0 (2026-12-01) | Apache-2.0 | Java |
| [MrRSS](https://github.com/DevXDojo/MrRSS) (desktop) | 2,682 | 2026-11-30 | — | GPL-3.0 | Go |
| [selfoss](https://github.com/fossar/selfoss) | 2,480 | 2026-11-28 | 2.19 (2022-10-12) | GPL-3.0 | PHP |
| [Fusion](https://github.com/0x2E/fusion) | 2,450 | 2026-12-01 | v1.3.2 (2026-11-24) | MIT | Go |
| [Meridian](https://github.com/iliane5/meridian) | 2,440 | 2025-05-30 | none | MIT | TypeScript |
| [zenfeed](https://github.com/glidea/zenfeed) | 1,723 | 2026-07-10 | v0.7.0 (2025-11-07) | AGPL-3.0 | Go |
| [Kagi kite-public](https://github.com/kagisearch/kite-public) | 1,108 | 2026-11-25 | — | MIT | Svelte |
| [Nextcloud News](https://github.com/nextcloud/news) | 1,017 | 2026-12-01 | 29.0.0 (2026-10-10) | AGPL-3.0 | PHP |
| [auto-news](https://github.com/finaldie/auto-news) | 915 | 2025-07-19 | helm-chart/0.9.15 (2024-11-10) | MIT | Python |
| [tt-rss (community fork)](https://github.com/tt-rss/tt-rss) | 895 | 2026-12-01 | none | GPL-3.0 | PHP |
| [Glean](https://github.com/LeslieLeung/glean) | 876 | 2026-12-01 | v0.3.0 (2026-11-23) | — | Python |
| [FeedMe](https://github.com/Seanium/FeedMe) | 748 | 2026-12-01 | — | — | — |
| [RSSBox](https://github.com/versun/RSSBox) (was RSS-Translator) | 684 | 2026-11-25 | — | GPL-3.0 | Python |
| [Oksskolten](https://github.com/babarot/oksskolten) | 518 | 2026-11-28 | v0.5.0 (2026-06-08) | AGPL-3.0 | TypeScript |
| [feeds.fun](https://github.com/Tiendil/feeds.fun) | 401 | 2026-11-26 | — | custom | Python |
| [Feedpushr](https://github.com/ncarlier/feedpushr) | 387 | 2026-02-04 | v3.4.1 (2025-01-25) | GPL-3.0 | Go |
| [RSSbrew](https://github.com/yinan-c/RSSbrew) | 301 | 2026-08-29 | v2026.1 (2026-08-29) | AGPL-3.0 | Python |
| [miniflux-ai](https://github.com/Qetesh/miniflux-ai) | 254 | 2026-06-22 | — | — | Python |
| [Krss](https://github.com/kue02/Krss) | 90 | 2026-12-01 | — | — | — |

### 3.2 Classic self-hosted readers

**FreshRSS** — the default recommendation for self-hosters.
- Standout features: multi-user with anonymous mode; Google Reader API (preferred) and Fever API; WebSub push; XPath scraping for sites without feeds; extensions; OpenID Connect and HTTP auth; "user queries" reshared as HTML, RSS or OPML; CLI; long list of compatible native clients (Capy Reader, Read You, FeedMe, Reeder Classic, NewsFlash, Fluent Reader and others). Source: [README](https://github.com/FreshRSS/FreshRSS).
- Praise: HN commenters repeatedly describe the same setup, FreshRSS as the sync backend with NetNewsWire, Reeder or FocusReader in front ([HN 45517134](https://news.ycombinator.com/item?id=45517134), [HN 47480507](https://news.ycombinator.com/item?id=47480507)).
- Complaints and requests (open issues by thumbs-up): subcategories (#3833, 19), save any article by URL (#5794, 18), rootless Docker (#8362, 18), clear duplicates (#948, 15), simpler full-text setup without hand-written CSS selectors (#9340). The README itself says the mobile web UI is missing some features.
- AI: only through third-party extensions, each under 100 stars ([ArticleSummary](https://github.com/LiangWei88/xExtension-ArticleSummary), [NewsAssistant](https://github.com/reply2future/xExtension-NewsAssistant)).

**Miniflux** — minimalist and opinionated.
- Standout features: Fever and Google Reader APIs plus its own REST API; keyboard shortcuts; home-screen install; regex include/exclude filters; rewrite and scraper rules; Readability parser; 25+ integrations (Wallabag, Readeck, Instapaper, Notion, ntfy, Telegram, Matrix, Apprise and more) and webhooks; passkeys, OIDC, reverse-proxy auth; tracker and tracking-parameter removal; media proxy; YouTube playback via youtube-nocookie or Invidious; podcast and video attachments. Source: [features page](https://miniflux.app/features.html).
- Praise: speed, simplicity, the API (HN 45517134).
- Complaints and requests: SQLite support (#1925, 91), deduplication (#797, 58), per-feed refresh frequency (#412, 50), entry tags (#253, 28), multiple categories per feed (#2575, 26), pull-to-refresh in the PWA (#2854, 12). A "daily feed summary" request (#2165) was closed.

**Tiny Tiny RSS** — the original project was retired on 2025-11-01 after the maintainer announced the shutdown on 2025-10-03. A long-time contributor continues it at [tt-rss/tt-rss](https://github.com/tt-rss/tt-rss) (895 stars, no tagged release). Sources: [Linuxiac](https://linuxiac.com/tt-rss-shuts-down-but-the-project-lives-on-under-a-new-fork), [AlternativeTo](https://alternativeto.net/news/2025/10/tiny-tiny-rss-to-shut-down-as-developer-ends-project-entirely-by-november-1st-2025), [NixOS discourse](https://discourse.nixos.org/t/tt-rss-project-is-ending-what-alternatives-exist/70484). Relevance: a pool of long-time users was pushed to look for alternatives, and the episode made "will this project survive?" a live question.

**CommaFeed** — Google Reader-style, Java. REST, Fever and Google Reader APIs; OIDC; auto-mark-as-read rules; keyboard shortcuts for almost everything; browser extension; H2, PostgreSQL, MySQL or MariaDB; native builds with low memory use. Source: [README](https://github.com/Athou/commafeed). Top request: automatic tagging of articles (#1151).

**Nextcloud News** — an RSS app inside Nextcloud with its own REST API and a documented client list. Only useful if the user already runs Nextcloud. Top open issue: sort order in merged views (#2626, 10). Source: [README](https://github.com/nextcloud/news).

**yarr** — single binary, SQLite or Postgres, desktop or server. A Fever API implementation exists in the repo (`src/server/fever.go`, `doc/content/configuration/fever.en.md`). An open issue discusses the project's future direction (#326). Source: [repo](https://github.com/nkanaev/yarr).

**selfoss** — PHP, SQLite by default, configured through `config.ini`. Last tagged release is 2.19 from October 2022, although the repository still receives commits. Source: [README](https://github.com/fossar/selfoss).

**NewsBlur** — hosted service that is also fully open source.
- Standout features: intelligence training (thumbs up or down on authors, tags, title keywords; full-text and regex classifiers on higher tiers); story clustering across feeds; track changes; newsletters by email; web feeds for pages without RSS; text view; saved searches; blurblogs; native iOS and Android apps. New in 2026: Ask AI with a choice of Claude, GPT, Gemini or Grok ([January](https://blog.newsblur.com/2026/01/16/ask-ai/)), Daily Briefing ([March](https://blog.newsblur.com/2026/03/25/daily-briefing/)), MCP server and CLI ([April](https://blog.newsblur.com/2026/04/01/mcp-server-and-cli/)). Source: [features](https://newsblur.com/features).
- Pricing: Premium $36/yr, Premium Archive $99/yr (Ask AI, briefing, clustering, MCP), Premium Pro $29/mo.
- Self-hosting: Docker Compose with PostgreSQL, MongoDB, Redis, Celery and Node services, Elasticsearch optional; AI features can run against Ollama, vLLM or another OpenAI-compatible server. Source: [README](https://github.com/samuelclay/NewsBlur). That is a heavy stack for one household.

### 3.3 Newer and AI-flavoured open source

**Folo** (formerly Follow) — 39.4k stars, from the RSSHub author.
- Features: unified timeline for articles, social, pictures, video, podcasts; newsletter inbox; RSSHub routes; actions (filter, star, rewrite, notify, summarise by rule); AI chat over an article, feed or everything; timeline summary; side-by-side translation; scheduled AI briefings; choice of model or own API key; MCP connections; text-to-speech; integrations with Obsidian, Readwise, Instapaper, Zotero, Readeck and others; apps for every platform. Source: [README](https://github.com/RSSNext/Folo).
- Complaints: the two most-upvoted open issues ask for custom or local LLM endpoints (#4782, #4663); deduplication (#780). A Privacy Guides thread calls its cloud AI "a deal breaker" while saying local summaries would be useful ([thread](https://discuss.privacyguides.net/t/folo-new-open-source-rss-reader/29539)).
- Self-hosting: the README documents none, and an issue asking how to run the backend (#2178) was closed with only a link to a private tracker. Treat it as a hosted product with open-source clients.

**Glance** — 38.4k stars. A YAML-configured dashboard with RSS, Reddit, Hacker News and YouTube widgets, a `custom-api` widget, single binary under 20 MB. It is not a reader: no read state, no background updates. Source: [README](https://github.com/glanceapp/glance). Requests include a Miniflux widget (#313, 14) and OIDC (#905, 17). Relevance: a large audience that would embed a "top stories" JSON endpoint.

**RSSHub** (47.5k) and **RSS-Bridge** (9.4k) — ecosystem pieces that generate feeds for sites without them. Folo, zenfeed and Oksskolten all integrate one of them.

**TrendRadar** — 64k stars, mostly a Chinese-language audience. Aggregates trending lists plus RSS, filters by keyword rules and AI interest matching, pushes to many channels (Telegram, email, ntfy, Slack, webhooks, WeChat Work, Feishu, DingTalk), AI translation, MCP server, deploys via Docker or GitHub Actions. Source: [README](https://github.com/sansan0/TrendRadar). Relevance: shows that "filter the noise and push me what matters", with zero-friction deployment, is what earns stars in this category.

**Oksskolten** — created March 2026, 518 stars. Full-text extraction for every article by default; on-demand AI summaries and translation with streaming; multi-turn chat; built-in MCP server; Meilisearch; feed auto-discovery, RSS-Bridge and LLM-inferred selectors for sites without feeds; FlareSolverr; offline PWA; passkeys and GitHub OAuth; single container with SQLite; multi-arch images. Providers: Anthropic, Gemini, OpenAI, plus DeepL and Google Translate. Sources: [README](https://github.com/babarot/oksskolten), [author's post](https://dev.to/babarot/i-built-a-self-hosted-rss-reader-with-ai-summarization-translation-and-an-mcp-server-316c). The author's stated pain points are the best short summary of the gap in the classics: full text is opt-in per feed in Miniflux and needs manual selectors in FreshRSS; Feedly's AI filtering costs $12.99/month.

**zenfeed** — 1.7k stars. YAML-driven label pipeline with custom prompts for scoring, classifying, summarising and filtering; routing and notifications based on labels; scheduled briefings; semantic search and chat; RSS export API; webhook and email; MCP server; defaults to a free Qwen model on SiliconFlow. Source: [README](https://github.com/glidea/zenfeed/blob/main/README-en.md). Last release November 2025.

**Glean** — 876 stars, active. Reader plus read-later and bookmarks; folders and tags; Google Reader and Fever endpoints with API tokens; browser extension; admin dashboard; embedding-based preference learning with a "smart folder" of high-scoring articles; PostgreSQL with pgvector. AI summaries, auto-tagging and a rule engine are on the roadmap, not shipped. States it is not production-ready. Source: [README](https://github.com/LeslieLeung/glean).

**feeds.fun** — 401 stars. Every entry gets tags (from an LLM, the feed, the domain); users write scoring rules over tags; filter and sort by score; single- and multi-user modes; OpenAI- or Gemini-compatible endpoints. Source: [README](https://github.com/Tiendil/feeds.fun). The closest project in spirit to this one's scoring.

**RSSbrew** — 301 stars. Middleware rather than a reader: aggregates feeds, applies boolean and regex filters, adds AI summaries, builds daily or weekly digests and emits a processed RSS feed for use in any reader. Any OpenAI-compatible model. Source: [README](https://github.com/yinan-c/RSSbrew). **miniflux-ai** (254) and **RSSBox** (684) follow the same "AI layer in front of your existing reader" pattern.

**Meridian** — 2.4k stars, no push since May 2025. Scrapes hundreds of sources, embeds articles, clusters them (UMAP and HDBSCAN), has an LLM analyse clusters and writes a daily brief. Brief generation is a manual notebook run; needs Cloudflare and a Google AI key; no tests. Source: [README](https://github.com/iliane5/meridian). The idea drew stars; the execution stalled.

**auto-news** — 915 stars, no push since July 2025. Pulls RSS, YouTube, Reddit and tweets, summarises with OpenAI, Gemini or Ollama, writes into Notion. Minimum 6 GB RAM. Source: [README](https://github.com/finaldie/auto-news).

**Feedpushr** — 387 stars, last release January 2025. A daemon that pushes filtered feed items to outputs (HTTP, email, readflow) with a plugin system. Source: [README](https://github.com/ncarlier/feedpushr).

**Fusion** — 2.45k stars, active. Single binary, Fever API, PWA, Google Reader-style shortcuts, feed auto-discovery, OIDC, and "no AI features by design". Source: [README](https://github.com/0x2E/fusion). Top requests: full-text fetch (#6), Google Reader API (#231), regex filters (#189), a demo site (#184).

**Others seen:** MrRSS (2.7k, desktop AI reader), FeedMe (748), Krss (90; single binary, AI summaries, rule engine, MCP), papr (607; native reader with an agent-facing CLI), Precis (94; stale since 2024). Karakeep (31k) is a bookmark manager with AI tagging; Miniflux added an integration for it after a 22-thumbs-up request (#2690).

### 3.4 Commercial benchmarks

**Feedly** — AI features (AI Feeds, mute filters, deduplication, summaries, RSS Builder) sit in Pro+; Enterprise covers threat and market intelligence. Source: [Feedly help](https://help.feedly.com/article/140-what-is-the-difference-between-feedly-basic-pro-and-teams). Third-party sources put Pro at about $6.99/month and Pro+ at about $12.99/month, with Enterprise from $1,600/month ([readless.app](https://www.readless.app/blog/feedly-pro-pricing-vs-readless-2026)). Complaint: the useful AI features are locked behind Pro+ or Enterprise ([GetApp reviews](https://www.getapp.com/marketing-software/a/feedly/reviews/)).

**Inoreader** — Pro is €6.67/month billed annually. The plan table lists rules (30), filters (50), monitoring feeds, web feeds with change tracking, newsletter feeds, social feeds, output feeds, email digests, PDF export, translation, text-to-speech, full-content loading, offline reading, IFTTT, Zapier and n8n integration, an API, and "Inoreader Intelligence" (summaries, mentions, suggested tags, intelligence reports, a choice of OpenAI, Mistral or Anthropic, personal API key). Source: [pricing page](https://www.inoreader.com/pricing). Complaint: price increases ([Lighthouse landscape article](https://lighthouseapp.io/blog/feed-reader-deep-dive)).

**Readwise Reader** — read-later plus RSS, newsletters, PDFs, EPUBs and YouTube transcripts. The August 2026 update added library-wide Ghostreader chat with citations and skills such as "Digest my reading" and "Triage my inbox", mobile chat, an MCP server and CLI, and improved text-to-speech. Source: [update](https://readwise.io/reader/update-aug2026). Complaints in reviews: no free tier, price.

**Feedbin** — $7/month or $70/year. Newsletters by email, YouTube channels, podcasts with resume position, and "actions" that star, mark as read or push-notify by rule. Source: [feedbin.com](https://feedbin.com/). Also open source, but not designed for casual self-hosting.

**Kagi News** (formerly Kite) — a free daily briefing built from community-curated RSS feeds, summarised by LLMs with source citations, translated, and published once a day as "a natural endpoint to news consumption". Sources: [Kagi blog](https://blog.kagi.com/kagi-news), [kite-public](https://github.com/kagisearch/kite-public). The launch thread reached 942 points ([HN 45426490](https://news.ycombinator.com/item?id=45426490)). Praise: the finite once-a-day ritual, the clean presentation. Complaints: the topics are not the user's own ("that's exactly why we have feeds that you can tune"), niche sources get lost, regional bias, no archive of previous days, summaries sometimes too short.

### 3.5 What users say, across sources

1. **Self-hosted backend plus native client is the dominant setup.** The read-state sync API is why FreshRSS is chosen (HN 45517134).
2. **Truncated feeds are the main pain**, and full-text that works without per-feed setup is valued (HN 45517134, Oksskolten author, Fusion #6, FreshRSS #9340). This project already does this.
3. **Duplicates and noise** are long-standing unmet requests in the classics (Miniflux #797, FreshRSS #948, Folo #780).
4. **AI is wanted on the user's terms**: own model, own key or local, and able to be switched off (Folo #4782 and #4663, Privacy Guides thread, NewsBlur's hide option, Fusion's "no AI by design").
5. **A finite briefing is attractive**, provided it is built from the user's own sources (Kagi thread).
6. **MCP servers became a standard feature in 2026** (NewsBlur, Readwise, Oksskolten, zenfeed, TrendRadar, Krss).
7. **Project survival matters** after tt-rss.

---

## 4. Synthesis

### 4.1 Table stakes the project lacks

Checked against the repo (section 2) and the market (section 3). Your list was mostly right; corrections first.

- **OPML import and export: already exists.** Not a gap.
- **Mobile UX: partly exists.** The layout is responsive; what is missing is installability (PWA) and client sync.
- **Not on your list but clearly expected:** a local or OpenAI-compatible LLM endpoint, and outgoing feeds.

| Table-stakes feature | Who has it | Status here |
|---|---|---|
| Client sync API (Google Reader, Fever) | FreshRSS, Miniflux, CommaFeed, Glean, yarr (Fever), Fusion (Fever), NewsBlur (own API) | Missing |
| Keyboard shortcuts | Miniflux, FreshRSS, CommaFeed, NewsBlur, Fusion, Folo | Missing |
| Installable PWA | Miniflux, Fusion, Oksskolten (offline) | Missing |
| Mute and filter rules | Miniflux, FreshRSS, CommaFeed, RSSbrew, Inoreader, Feedly (Pro+), Feedbin, Folo, Kagi News | Missing |
| Feed discovery from a site URL | Miniflux, Fusion, Oksskolten, Feedly | Missing |
| User-defined categories, folders or tags | All classic readers | Missing (five fixed categories) |
| Multi-user and SSO (OIDC, proxy auth) | FreshRSS, Miniflux, CommaFeed, Glean, feeds.fun, Fusion (OIDC) | Missing (single env-defined admin) |
| Send-to integrations and webhooks | Miniflux (25+), Folo, Inoreader, FreshRSS (sharing) | Missing |
| Outgoing feeds | FreshRSS, RSSbrew, zenfeed, Inoreader, NewsBlur | Missing |
| Bring-your-own LLM endpoint | NewsBlur self-hosted, feeds.fun, RSSbrew, zenfeed, FreshRSS extension, auto-news; top request at Folo | Missing (OpenRouter only) |
| Podcast and YouTube handling | Miniflux, Feedbin, NewsBlur, Folo, Inoreader | Missing |
| Newsletter ingestion by email | NewsBlur, Feedbin, Inoreader, Folo, Readwise | Missing; expensive to self-host, see 4.4 |
| Multi-arch image, light install | Oksskolten, Fusion, yarr, Miniflux, Glean | amd64-only by the look of the workflow; six services |

### 4.2 Where the AI angle can be clearly better

1. **Story clusters with coverage comparison.** The project already has embeddings, deduplication, per-article sentiment, translation and a multi-source coverage bonus. Showing duplicates as one story with "covered by 5 sources", the sentiment spread across them and translated titles from foreign outlets is something no surveyed self-hosted product does in a working state. Kagi does it for Kagi's sources; NewsBlur clusters by fuzzy title match on its $99 tier; Meridian stalled.
2. **A finite daily briefing over the user's own feeds, with citations.** This answers the main criticism of Kagi News (not my sources, niche sources lost) while keeping what people praised (an endpoint to news consumption). Digests already exist; the step is from a generated text to a browsable, sectioned page with an archive.
3. **Always-on enrichment at no cost, with a fallback.** Competitors mostly offer a "summarise" button backed by a paid key. Here every article arrives categorised, summarised, translated and scored. Extending that to a local model makes it the only pipeline that runs free, local and unattended.
4. **Explainable, tunable ranking.** The score tooltip and sentiment slider are unique. Adding transparent boost and bury rules over the AI keywords (the feeds.fun model) or thumbs-up training (the NewsBlur model) gives personalisation without a black box.
5. **Natural-language rules in both directions.** Context-prompt alerts already exist. The same machinery can mute ("no celebrity gossip", "no sports transfers") using the keyword-first hybrid to keep AI calls low. Feedly charges Pro+ for mute filters.
6. **AI enrichment inside any client.** Serving summaries, AI categories and score-ordered virtual feeds through outgoing feeds or a Google Reader API puts the AI layer into NetNewsWire, Reeder or an existing FreshRSS, which RSSbrew and miniflux-ai show there is demand for.
7. **Agent access.** The RAG search tool already exists; an MCP server exposes it, alerts and digests to Claude, ChatGPT or local agents, matching what NewsBlur and Readwise shipped in 2026.
8. **Cross-language reading.** Translation of everything into the reader's languages is rarer than summaries. Combined with clusters it becomes "how the German, French and US press cover the same event".

### 4.3 Ranked shortlist

Ranked by adoption impact, fit with existing code and effort. **[A]** marks the candidates most likely to drive adoption and stars.

| # | Candidate | Effort | Adoption |
|---|---|---|---|
| 1 | Bring-your-own LLM endpoint (Ollama, OpenAI-compatible) | M | [A] |
| 2 | Frictionless install: multi-arch image, lighter compose, demo | S | [A] |
| 3 | Installable PWA | S | [A] |
| 4 | Keyboard shortcuts with help overlay | S | |
| 5 | Mute and filter rules, keyword then AI | S–M | |
| 6 | Outgoing feeds and JSON, with API tokens | S–M | [A] |
| 7 | Story clusters and coverage view | M–L | [A] |
| 8 | Daily Briefing page with archive and email delivery | M | |
| 9 | Feed discovery and source helpers | S | |
| 10 | Google Reader-compatible API (plus Fever) | L | [A] |
| 11 | Personal relevance: boost and bury rules, feedback | M | |
| 12 | MCP server | M | [A] |
| 13 | Send-to integrations and generic webhook | S–M | |
| 14 | User-defined categories and tags | M | |
| 15 | Multi-user household and SSO | M–L | |

**1. Bring-your-own LLM endpoint** — M — [A]
- User value: run enrichment, chat and embeddings against Ollama, LM Studio, vLLM or any OpenAI-compatible URL; no data leaves the house; no dependence on OpenRouter's free tier.
- Evidence: Folo's two most-upvoted open issues (#4782, #4663); Privacy Guides thread; NewsBlur self-hosted, feeds.fun, RSSbrew, zenfeed, auto-news and the FreshRSS extension all support it.
- Validation: unit tests with a stub platform; integration test against a fake OpenAI-compatible HTTP server; screenshot of the settings and AI-stats pages showing the local provider and model.
- Dependencies: provider abstraction in `ModelFailoverPlatform`, `ModelDiscoveryService` and `EmbeddingService` (hard-coded URL). Embedding dimension must match the pgvector column, so a model change needs a re-embed path.
- Slices: (a) configurable base URL and model for chat completions, (b) embeddings, (c) settings UI and docs.

**2. Frictionless install** — S — [A]
- User value: runs on a Raspberry Pi or ARM NAS; one command to try; a demo to look at before installing.
- Evidence: Fusion #184 asks for a demo site; FreshRSS-frontend Frirss leads with a live demo; Oksskolten, Fusion, yarr and Miniflux ship multi-arch or single-binary; `publish.yml` shows a single-platform build.
- Validation: CI job asserting both `linux/amd64` and `linux/arm64` in the published manifest; smoke test that boots the compose file and polls `/health`; screenshot of a read-only demo mode banner.
- Dependencies: none. Optional: a slim compose profile that runs one combined worker and drops PgBouncer for single-user installs.

**3. Installable PWA** — S — [A]
- User value: add to home screen, full-screen app, app icon; later offline shell and pull-to-refresh.
- Evidence: Miniflux, Fusion, Oksskolten; Miniflux #2854; issue #230 here shows mobile clients are already wanted, and a PWA is the cheap first step.
- Validation: test that `/manifest.webmanifest` and the service worker are served with correct headers; Playwright mobile-viewport screenshot; Lighthouse installability check.
- Dependencies: none. Web push would be a later, separate package.

**4. Keyboard shortcuts** — S
- User value: `j`/`k` to move, `o` or Enter to open, `m` read, `s` bookmark, `/` search, `?` help, `g` then a letter to navigate.
- Evidence: Miniflux, FreshRSS, CommaFeed, NewsBlur, Fusion, Folo. Power users will not consider a reader without them.
- Validation: Playwright key presses asserting focus and read state; screenshot of the help overlay.
- Dependencies: none (plain TypeScript, existing htmx endpoints).

**5. Mute and filter rules** — S–M
- User value: hide or auto-mark-read by keyword, regex, source or category; optional AI rule in plain language.
- Evidence: Miniflux, FreshRSS, CommaFeed, RSSbrew, Feedbin actions, Inoreader filters, Feedly mute filters (Pro+), Fusion #189, Kagi custom filter keywords.
- Validation: unit tests on the matcher; integration test that a matching article is hidden; screenshot of the rules page and a "muted by rule X" indicator.
- Dependencies: reuse the alert-rule matcher and hybrid evaluation. Decide whether muted articles are hidden or deleted (hide is safer).

**6. Outgoing feeds and JSON** — S–M — [A]
- User value: subscribe to "top stories", a category, a saved search, bookmarks, alert matches or digests from any reader; embed a JSON "top stories" endpoint in Glance or Homepage dashboards. Lets people adopt the AI layer without leaving their reader.
- Evidence: FreshRSS user queries, RSSbrew, zenfeed RSS export, Inoreader output feeds, NewsBlur tag feeds; miniflux-ai and RSSBox exist purely to do this; Glance #313.
- Validation: integration tests validating Atom and JSON output against a schema; screenshot of the feed-link UI; a documented Glance widget snippet.
- Dependencies: per-user API tokens (small enabler, shared with #10 and #12).

**7. Story clusters and coverage view** — M–L — [A]
- User value: one card per story with all covering sources, sentiment spread and translated headlines; mark the whole story read at once.
- Evidence: Kagi News (942 HN points), Meridian (2.4k stars for the idea alone), NewsBlur clustering, Feedly dedup; Miniflux #797 (58), FreshRSS #948 (15), Folo #780.
- Validation: unit tests on cluster assignment with fixture embeddings; integration test that near-duplicates share a cluster; screenshot of a clustered card and its expanded source list.
- Dependencies: embeddings for all articles (needs #1 or OpenRouter key; rule-based fallback via title similarity already exists); change deduplication from drop to link.
- Slices: (a) keep duplicates and store a cluster id, (b) "also covered by" list on the card, (c) cluster-level read state, (d) sentiment and language comparison.

**8. Daily Briefing page** — M
- User value: a finite, sectioned page (top stories, per category, long reads, quiet sources), each item cited, with an archive of previous days and optional email delivery.
- Evidence: Kagi News praise; NewsBlur Daily Briefing (March 2026); Folo AI tasks; zenfeed briefings; Readwise "Digest my reading"; Kagi users asking for an archive.
- Validation: integration test on section assembly with and without AI; screenshot of the briefing and the archive list; mailer test for the email variant.
- Dependencies: existing digest generation; better with #7.

**9. Feed discovery and source helpers** — S
- User value: paste a site URL and get its feeds; paste a YouTube channel, subreddit or Mastodon profile and get the right feed URL; optional RSSHub or RSS-Bridge base URL.
- Evidence: Miniflux, Fusion, Oksskolten, Feedly; Lighthouse's feed finder is cited on HN.
- Validation: unit tests with HTML fixtures; screenshot of the discovery result list in the add-source form.
- Dependencies: existing `/sources/validate-url` and preview partial.

**10. Google Reader-compatible API (plus Fever)** — L — [A]
- User value: use NetNewsWire, Reeder, Read You, Capy Reader, FeedMe or NewsFlash with synced read and starred state.
- Evidence: FreshRSS, Miniflux, CommaFeed, Glean; Fusion #231 and #236; the HN threads above.
- Validation: integration tests replaying recorded client requests; a manual check with one real client per platform; screenshot of the API-password settings page.
- Dependencies: API tokens (#6). Design question: map sources to subscriptions, categories to labels, bookmarks to starred, and expose score-ordered and briefing views as virtual labels, with the AI summary prepended to content.
- Slices: Fever first (small surface), then the Google Reader subset that NetNewsWire and Reeder use.

**11. Personal relevance** — M
- User value: "more like this" and "less like this" on keywords, sources and categories, shown as editable rules and reflected in the score tooltip.
- Evidence: NewsBlur training, feeds.fun tag scoring, Glean smart folder; CommaFeed #1151.
- Validation: unit tests on scoring with rules; screenshot of the rule list and the tooltip showing the rule's contribution.
- Dependencies: existing `ScoringService` and keyword extraction; per-user storage.

**12. MCP server** — M — [A]
- User value: ask an assistant "what did my feeds say about X this week", manage alerts and sources from an agent.
- Evidence: NewsBlur (April 2026), Readwise (August 2026), Oksskolten, zenfeed, TrendRadar, Krss, Folo.
- Validation: integration tests calling each tool over the transport; a recorded session against a real client in the docs.
- Dependencies: API tokens (#6); reuse `ArticleSearchTool`.

**13. Send-to integrations and webhook** — S–M
- User value: send an article to Wallabag, Readeck, Karakeep, Instapaper or Readwise on bookmark; fire a generic webhook on bookmark, alert or digest.
- Evidence: Miniflux's 25+ integrations and its Hoarder request (#2690, 22), Folo integrations, Inoreader n8n and Zapier.
- Validation: unit tests with a mock HTTP client; screenshot of the integrations settings and the per-article action.
- Dependencies: none. Start with the generic webhook, then one service per package.

**14. User-defined categories and tags** — M
- User value: own topics beyond the five seeded ones, with the AI classifying into them.
- Evidence: every classic reader; FreshRSS #3833 (19) and #6081, Miniflux #253 (28) and #2575 (26).
- Validation: integration test that a new category appears in the AI prompt and the rule-based classifier; screenshot of category management.
- Dependencies: categorisation prompt and rule-based keyword lists must become data-driven.

**15. Multi-user household and SSO** — M–L
- User value: separate read state, bookmarks, slider and alerts per person; login through Authelia, Authentik or Keycloak.
- Evidence: FreshRSS (multi-user, OIDC; LDAP request #1053, 19), Miniflux, CommaFeed, Glean, Fusion (OIDC), Glance #905 (17).
- Validation: functional tests on isolation between two users; screenshot of user management and an OIDC login.
- Dependencies: audit which settings are global and which are per user. Reverse-proxy header auth is the smallest first slice.

### 4.4 Considered and left off

- **Newsletter ingestion by email.** Common in hosted products, but it needs inbound mail on a self-hosted box. Documenting kill-the-newsletter as a bridge costs nothing.
- **Podcast and YouTube handling.** Enclosure player and YouTube embed are M and expected by generalist readers, but they are off-centre for a news-ranking product. YouTube transcript summaries would be the AI version (L).
- **Text-to-speech and audio briefings.** Present in Inoreader, Folo, NewsBlur and Readwise; high effort and model cost.
- **AI feed builder for sites without RSS.** Oksskolten infers selectors with an LLM; FreshRSS #9340 asks for it. Interesting, but L and fragile. Pointing at RSSHub or RSS-Bridge (#9) covers most of the need.
- **Native apps (issue #230).** A PWA (#3) and a client API (#10) reach the same users sooner.

### 4.5 Sequencing note

Three small packages unlock several others: API tokens (for #6, #10, #12), the provider abstraction (for #1, and local embeddings for #7), and keeping duplicates instead of dropping them (for #7, #8). The S items (#2, #3, #4, #9) are independent and each fits one PR with a screenshot.

Two observations outside the feature list, both relevant to stars:
- The project name "News Aggregator" is generic and hard to search for; every competitor above has a distinctive name.
- Listings such as awesome-selfhosted and selfh.st are where this audience discovers tools; a tagged release, a demo and a multi-arch image are the usual prerequisites.

---

## 5. Personas

**Homelab Hannes — the self-hoster**
- Who: runs 20 or more containers on a mini PC, NAS or Raspberry Pi behind Traefik or Caddy with Authelia or Authentik; finds tools through self-hosting communities and lists.
- Goals: one compose file, low memory, ARM support, SSO, backups, no cloud dependencies; likes running Ollama on hardware he already owns.
- Frustrations: heavy multi-service stacks (NewsBlur's Postgres, Mongo, Redis, Celery); projects that die (tt-rss); AI that needs a cloud key; no demo to try first.
- Cares most about: #1 own LLM endpoint, #2 install, #15 SSO, #3 PWA, `/health`, OPML.

**Migrating Mia — the RSS power user**
- Who: 200–500 feeds, years on FreshRSS, Miniflux or Inoreader; reads on NetNewsWire, Reeder or Read You; drives everything from the keyboard.
- Goals: get through the unread count quickly; never see the same story five times; full text without per-feed setup; keep her client.
- Frustrations: duplicates, noisy feeds, truncated articles, price rises on hosted services, readers that ignore the keyboard.
- Cares most about: #4 shortcuts, #5 mute rules, #10 client API, #7 clusters, #6 outgoing feeds, #14 own categories.

**Portfolio Paul — the news-heavy professional**
- Who: private investor, analyst or consultant who tracks companies, sectors and policy across languages; has little time. The existing alert fixtures ("I hold CF Industries and K+S…") are written for him.
- Goals: not miss an event that matters to his positions; a five-minute morning overview; ask questions over the archive.
- Frustrations: Feedly's AI behind Pro+ and Enterprise pricing; alert noise; the same wire story from ten outlets; foreign-language sources he cannot skim.
- Cares most about: AI alerts (exist), #8 briefing, #7 clusters and coverage, #12 MCP, #13 webhooks, translation (exists).

**Privacy-minded Petra — the careful reader**
- Who: de-Googled, pays for Kagi or uses SearXNG, reads RSS to avoid algorithmic feeds; sceptical of AI but open to it if it runs locally.
- Goals: no reading data sent to third parties; no trackers; control over which AI features run.
- Frustrations: Folo's cloud AI; telemetry; AI features that cannot be turned off.
- Cares most about: #1 local model, the rule-based fallback (exists), per-feature AI switches, tracker stripping and an image proxy, data export.

**Calm-news Clara — the overwhelmed household reader**
- Who: non-technical partner or family member on an instance someone else set up; reads on her phone; follows German, English and French sources.
- Goals: be informed in ten minutes and then stop; less negativity and clickbait; everything in her language.
- Frustrations: endless feeds, doomscrolling, having to manage sources or settings.
- Cares most about: #8 daily briefing, the sentiment slider (exists), #3 PWA, translation (exists), #5 mute topics, #15 her own account.

---

## 6. Effort and value at a glance

| | Small | Medium | Large |
|---|---|---|---|
| **High adoption impact** | #2 install, #3 PWA, #6 outgoing feeds | #1 own LLM, #12 MCP | #7 clusters, #10 client API |
| **Retention and depth** | #4 shortcuts, #9 discovery | #5 mute rules, #8 briefing, #11 relevance, #13 send-to, #14 categories | #15 multi-user |

---

## 7. PITCH.md claims that no longer hold

For whoever next edits the pitch. (Applied in `PITCH.md` "How It Compares" on 2026-12-02.)

- "The only self-hosted aggregator with free AI enrichment": zenfeed defaults to a free Qwen model, Glean lists a Cloudflare Workers AI provider for classification, and several others run on local models.
- Readwise Reader "AI summarization: No": Ghostreader summarises and chats over the library.
- Inoreader "Multi-language translation: No": translation is on its plan table.
- Feedly and Inoreader "Content deduplication: No": third-party sources say Feedly's AI deduplicates and that Inoreader has duplicate filters (not confirmed on the official pages).
- Miniflux and FreshRSS rows are accurate for core, but FreshRSS has AI summary extensions and miniflux-ai exists as an add-on.
- "Real-time push: No" for FreshRSS ignores WebSub on the ingestion side (different mechanism, but worth precise wording).
- The table omits the projects that are now the closest comparisons: Oksskolten, zenfeed, Glean, feeds.fun, Folo, Kagi News, NewsBlur.

---

## 8. Not verified

- **Reddit (r/selfhosted).** My search and fetch tools could not access reddit.com, so no Reddit thread is cited. User sentiment comes from Hacker News, GitHub issues, the Privacy Guides forum and blogs.
- **Feedly and Readwise prices.** Taken from third-party pages that disagree with each other; the official pricing pages were not read. Feedly's plan structure is from its help centre.
- **Inoreader plan limits.** The pricing page did not make clear which limits belong to Free and which to Pro, or whether AI features are available on Free.
- **Folo backend.** I found no self-hosting documentation and one unanswered issue; I did not confirm whether the server code is published. Folo's pricing was not confirmed.
- **Kagi News cadence.** The blog says once a day; the repository README reportedly says three times a day.
- **This project's image architecture.** Inferred from `publish.yml` (plain `docker build`); I did not inspect the published manifest.
- **Symfony MCP tooling.** I did not check the current state of an MCP bundle for Symfony; the M estimate for #12 assumes one is usable.
- **Client compatibility details** for the Google Reader and Fever APIs (which client needs which endpoints) come from project READMEs, not from testing.
- **Dibao, Readspace, Newscope, Ember.** Seen only in search snippets; not examined. Newscope and Ember have 0 and 6 stars.
- **Nextcloud News, selfoss, yarr, CommaFeed user sentiment.** Little discussion found; entries rely on READMEs and issue trackers.
- **Miniflux maintainer's position on AI features.** One related request was closed; I found no stated policy.
- **Dormancy.** Meridian and auto-news are called dormant on the basis of last-push dates only.

---

## 9. Sources

Project pages
- FreshRSS: https://github.com/FreshRSS/FreshRSS
- Miniflux features: https://miniflux.app/features.html
- tt-rss fork: https://github.com/tt-rss/tt-rss
- CommaFeed: https://github.com/Athou/commafeed
- Nextcloud News: https://github.com/nextcloud/news
- yarr: https://github.com/nkanaev/yarr
- selfoss: https://github.com/fossar/selfoss
- NewsBlur: https://github.com/samuelclay/NewsBlur and https://newsblur.com/features
- NewsBlur 2026 posts: https://blog.newsblur.com/2026/01/16/ask-ai/ , https://blog.newsblur.com/2026/03/25/daily-briefing/ , https://blog.newsblur.com/2026/04/01/mcp-server-and-cli/
- Folo: https://github.com/RSSNext/Folo
- Glance: https://github.com/glanceapp/glance
- RSSHub: https://github.com/DIYgod/RSSHub
- RSS-Bridge: https://github.com/RSS-Bridge/rss-bridge
- TrendRadar: https://github.com/sansan0/TrendRadar
- Oksskolten: https://github.com/babarot/oksskolten and https://dev.to/babarot/i-built-a-self-hosted-rss-reader-with-ai-summarization-translation-and-an-mcp-server-316c
- zenfeed: https://github.com/glidea/zenfeed
- Glean: https://github.com/LeslieLeung/glean
- feeds.fun: https://github.com/Tiendil/feeds.fun
- RSSbrew: https://github.com/yinan-c/RSSbrew
- Meridian: https://github.com/iliane5/meridian
- auto-news: https://github.com/finaldie/auto-news
- Feedpushr: https://github.com/ncarlier/feedpushr
- Fusion: https://github.com/0x2E/fusion
- miniflux-ai: https://github.com/Qetesh/miniflux-ai
- RSSBox: https://github.com/versun/RSSBox
- FreshRSS AI extensions: https://github.com/LiangWei88/xExtension-ArticleSummary , https://github.com/reply2future/xExtension-NewsAssistant
- Karakeep: https://github.com/karakeep-app/karakeep
- Kagi News: https://blog.kagi.com/kagi-news and https://github.com/kagisearch/kite-public
- Feedly plans: https://help.feedly.com/article/140-what-is-the-difference-between-feedly-basic-pro-and-teams
- Inoreader pricing: https://www.inoreader.com/pricing
- Readwise Reader update: https://readwise.io/reader/update-aug2026
- Feedbin: https://feedbin.com/

Discussion and commentary
- HN, "The RSS feed reader landscape": https://news.ycombinator.com/item?id=45517134 (article: https://lighthouseapp.io/blog/feed-reader-deep-dive)
- HN, "PC Gamer recommends RSS readers…": https://news.ycombinator.com/item?id=47480507
- HN, "Kagi News": https://news.ycombinator.com/item?id=45426490
- HN, "Kite News": https://news.ycombinator.com/item?id=44518473
- Privacy Guides, Folo thread: https://discuss.privacyguides.net/t/folo-new-open-source-rss-reader/29539
- tt-rss shutdown: https://linuxiac.com/tt-rss-shuts-down-but-the-project-lives-on-under-a-new-fork , https://alternativeto.net/news/2025/10/tiny-tiny-rss-to-shut-down-as-developer-ends-project-entirely-by-november-1st-2025 , https://discourse.nixos.org/t/tt-rss-project-is-ending-what-alternatives-exist/70484
- Feedly pricing (third party): https://www.readless.app/blog/feedly-pro-pricing-vs-readless-2026 , https://www.getapp.com/marketing-software/a/feedly/reviews/
- Self-hosted reader round-ups: https://itsfoss.com/self-hosted-rss-feed-readers/ , https://selfhosting.sh/best/rss-readers/

GitHub issues cited by number are in the respective repositories, e.g. https://github.com/miniflux/v2/issues/797 , https://github.com/FreshRSS/FreshRSS/issues/3833 , https://github.com/RSSNext/Folo/issues/4782 , https://github.com/0x2E/fusion/issues/231 . Thumbs-up counts were read on 2026-12-01.
