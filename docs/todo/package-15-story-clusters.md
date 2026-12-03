# Package 15: Story clusters, coverage comparison and daily briefing

The owner approved this on 2026-12-03. It covers items 7 (story clusters and coverage view) and 8 (daily briefing) of
section 4.3 in `docs/research/competitor-analysis-2026-12.md`, plus the sequencing note in 4.5: keep duplicates
instead of dropping them. Kagi News showed the demand (942 HN points) and Meridian drew 2.4k stars for the idea alone.
No self-hosted reader offers working story clusters over the user's own feeds. Today `DeduplicationService` drops a
new item when its URL, content fingerprint or title (`similar_text` ≥ 0.85 against the last 1000 titles, any source)
matches an existing article. So the app loses exactly the signal a story view needs: which other outlets covered the
same event. The owner's requirement: **rule-based first, AI only as enhancement.** Clusters, the coverage view and the
briefing must work fully without an API key.

## Decisions

- **Data model.** New entity `App\Article\Entity\StoryCluster`, table `story_cluster`, with these columns: `id`,
  `first_seen_at`, `last_seen_at`, `article_count`, `source_count` (denormalised for badges and ranking),
  `coverage_text` (JSON, AI, nullable), `coverage_source_count` (sources when the AI text was written),
  `coverage_requested_at`. `article.cluster_id` is a nullable FK with `ON DELETE SET NULL` and an index. The `article`
  migration is written by hand, because the `vector` column breaks `doctrine:migrations:diff`. Single articles stay
  unclustered (`cluster_id` NULL); a cluster is created only when a second member arrives, so the table stays small.
  Clusters live in the Article context (`App\Article\Cluster\`), because deduplication is there and a separate context
  would create a cycle with `FetchSourceHandler`.
- **What stays a duplicate.** The same URL (unique column), or the **same source** with the same fingerprint or a
  title `similar_text` ≥ 0.85. That second case covers an outlet that reposts with a new URL. The title scan only
  looks at that source's last 200 titles instead of 1000 titles from all sources. An item from **another source** that
  matched before is now stored and attached to the story. The duplicates dropped before this change were never stored
  and cannot come back, so clusters start at the deploy. `app:cluster-articles --since=7d` runs the rules over the
  articles already in the database, so the views are not empty on day one (the standalone seed runs it too).
  `AiDeduplicationService` is a placeholder that never calls a model. It is removed.
- **Rule-based similarity.** `StoryTokenizer` builds the tokens from the title plus the rule-based keywords:
  1. `mb_strtolower`, then split on `[^\p{L}\p{N}]+`.
  2. Drop tokens shorter than 3 characters (numbers with 2 or more digits stay) and stop words. The stop words come
     from one shared EN/DE/FR list, `App\Shared\Text\StopWords`, which replaces the two lists in Enrichment.
  3. Cut each token to 6 characters as a cheap stem ("elections" becomes "electi", "Wahlen" becomes "wahlen").
  4. Accents are not stripped: no `Normalizer`, because the standalone app's trimmed ICU data might not include it.

  `StorySimilarity` scores two articles:
  - The same fingerprint from another source counts as a match (wire copy).
  - Otherwise the Dice coefficient `2|A∩B| / (|A|+|B|)` must be ≥ 0.5, with at least 3 shared tokens, at least 2 of
    them from the titles (keywords alone never decide).

  Candidates are articles whose `COALESCE(published_at, fetched_at)` is within 48 h of the new article. The new
  article joins the cluster of its best match. Two limits stop slow drift into ongoing topics: a cluster takes no
  members once its `first_seen_at` is older than 7 days, and the new article must share at least 2 title tokens with
  the cluster's first member. If the matches lie in two clusters (two workers raced), the newer cluster is merged into
  the older one. The thresholds are constants tuned on `tests/Fixtures/Cluster/story-pairs.php`: about 80 labelled
  EN/DE headline pairs, including hard negatives (same person but a different event, sports results, recurring
  columns). A test requires precision ≥ 0.95 and recall ≥ 0.6, because a wrong merge is worse than a missed one.
- **When clustering runs.** Synchronously in Phase 1, inside `FetchSourceHandler` and before `ArticleCreated`, so a
  story never shows up as a second card and then collapses. The cost is one DQL query per fetch: id, title, keywords,
  fingerprint, source and cluster of at most 3000 articles from the last 48 h. These are tokenised once per handler
  call into an in-memory set with an inverted token index, and new articles are added to the set as they are stored.
  There are no AI calls and no new embedding calls.
- **Embeddings refine, never required.** `StoryClusterRefiner` runs in `GenerateEmbeddingHandler` after it stores a
  vector. It uses only vectors whose `embedding_model` is the configured one. Cosine similarity is computed in PHP from
  the TEXT column against the candidates in the window that have such a vector, so there is no pgvector query and it
  works the same on SQLite.
  - Join: cosine ≥ 0.88 (calibrated to 0.72 in step 4) joins the best match's cluster, or forms one with an unclustered article. No shared tokens are
    needed, so cross-language coverage clusters.
  - Detach: a member that joined by title rules (not by fingerprint) leaves its cluster if its cosine is below 0.5 to
    the first member and below 0.6 to every other member (calibrated to 0.4 and 0.45 in step 4).

  Without a key or without vectors, nothing happens and the rule result stands.
- **Which card stands for a story.** `StoryClusterCondition::representative('a', ...)` is a DQL condition:
  `a.cluster IS NULL OR NOT EXISTS` an earlier member (lower id) of the same cluster that passes the same filters as
  the list (mute rules through `MuteRuleRepository::notMutedCondition` on the inner alias, unread, category). A muted
  source therefore never hides a story that others cover. A story that gains a new source shows again under "Unread"
  with the new member as its card.

  The condition applies to `findPaginated` (dashboard, outgoing feeds, MCP `latest_articles`),
  `countUnreadByCategory` and the digest selection. The source filter shows every article of that source. The reader
  API keeps every member: a feed in a reader app should list all of its items.
- **Newest-first order: a new source lifts the story** (owner decision 2026-12-03, after step 3 left it open). In the
  newest-first list (dashboard without the mood slider, outgoing feeds, MCP `latest_articles`) a story's card sorts
  by `story_cluster.lifted_at` when that is later than the card's own `COALESCE(published_at, fetched_at)`.
  `lifted_at` is the report time of the latest member whose source had no earlier member in the story and that was
  reported within 24 h of the story's first report (`first_seen_at`). Further articles of a source already in the
  story and later joins do not lift it. The score order (digests) and the mood slider's order stay as they are; a
  source's list and the bookmarks show every article at its own time.
- **UI.**
  - On the card: a badge "N sources" (`data-card-cluster`) that links to the story.
  - Story page `/stories/{id}` (also opened in `#reader-pane`) with the coverage comparison.
  - Opening a story card in the web app marks every visible member read. API writes (Fever, Google Reader, MCP) stay
    per item.
  - A new member updates the badge through Mercure (topic `story-updated`) instead of adding to the "new articles"
    banner.
  - New pages need entries in `NavigationExtension::activeItem()` and in the shortcuts dialog.
- **Coverage without AI.** For each member:
  - source, time relative to the first report ("first", "+2 h")
  - tone chip (`sentimentScore`) and the cluster's sentiment spread (min, max, mean)
  - headline in the display language, with the original when translated
  - rule-based summary
  - "same text as X" when the fingerprints are equal
  - "stresses": keywords no other member has, as a set difference

  **With AI**, `AiCoverageComparison` decorates `RuleBasedCoverageComparison` (Enrichment context, the usual pattern).
  It makes one call per cluster and returns JSON `{overview, sources: [{article_id, stresses, omits}]}`, which passes
  a quality gate (every id known, length limits) and is stored in `coverage_text`.
- **Briefing extends Digest, no parallel feature.** `DigestConfig::$kind` is `digest` (as today) or `briefing`.
  Scheduling, logs, retention, the Atom feed, notification delivery and MCP `latest_digest` are already there.
  - **Selection.** Stories since the last run (24 h on the first run), ranked by `source_count` and then the best
    member score. Sections are "Top stories" (2 or more sources, at most 5) and one section per category (at most 3
    each). The total is capped by `articleLimit`.
  - **Mute rules.** Briefings apply them, as a reading surface. Plain digests keep ignoring them, as documented.
  - **Stored log.** `DigestLog` gets `stories` (JSON snapshot: title, sources, article ids, section, text), so the
    archive still renders after article retention has removed the articles. It shows titles without links then.
  - **Text.** The AI writes one paragraph per story with `[n]` citations mapped to article ids. Without AI, the text is
    the title, "Covered by A, B, C" and the first member's rule-based summary.
  - **Plain digests change too.** They now list one line per story with "+N sources". Otherwise the kept duplicates
    would repeat a story. This is the one visible change to an existing feature.
- **MCP, feeds, reader API.**
  - New MCP read tool `get_story` (article id or story id → members, sources, times, sentiment, coverage text).
  - `latest_articles` and `get_article` return `story_id` and `source_count`.
  - `latest_digest` gets an optional `kind`.
  - Outgoing feeds collapse through the representative condition and carry `na:sources`.
  - Fever and Google Reader stay unchanged (per-feed items).
  - Chat (`ArticleSearchTool`) keeps only the best member per story so the context is not filled with copies.
- **Alerts.** `ArticleCreatedSubscriber` skips a rule that an earlier member of the same cluster already matched, so
  one story raises one alert. A member that joins later through embeddings may still have alerted; that is accepted.
- **Retention.** `app:cleanup` calls `StoryClusterRepository::pruneAfterArticleRemoval()` after
  `ExpiredArticleRemover`. One DQL update recomputes the counts. Clusters with fewer than 2 members get their last
  member detached and are deleted. Briefing logs follow `RETENTION_LOGS` like every `DigestLog`.
- **Standalone app.** The schema comes from the mapping (`doctrine:schema:create`). All queries are DQL, cosine runs in
  PHP and no ICU normalisation is used. The new pages are covered by `node-poc.mjs --crawl`. The bundle builds without
  a key, so the rule path is what it ships.
- **AI cost.**
  - Clustering: 0 calls.
  - Coverage text: only for clusters with 3 or more sources and `last_seen_at` within 24 h. It is written again only
    when a cluster has gained 2 or more sources since the last text, at most 3 times per cluster. Daily cap
    `COVERAGE_DAILY_LIMIT` (Settings UI, default 40).
  - Briefing: 1 call per briefing.
  - Estimate with about 60 sources: 20–40 calls per day.
  - Coverage jobs go through `ai.platform.app` on `async_background`, so they never count toward the enrich queue
    depth or push enrichment onto the paid model.

## Steps

1. **Clusters, rule-based** — `StoryCluster`, the hand-written migration (table, `article.cluster_id`, index),
   `StopWords`, `StoryTokenizer`, `StorySimilarity`, `StoryClustererInterface` plus `RuleBasedStoryClusterer` in
   Phase 1 (deduplication unchanged for now), the merge rule, the representative condition in every list above, the
   "N sources" badge, `app:cluster-articles` (rules only) and pruning in `app:cleanup`.
   Tests:
   - unit tests for tokenizer and similarity, including the fixture with precision ≥ 0.95 and recall ≥ 0.6
   - integration: two near-duplicates from two sources share a cluster; a muted lead does not hide the story; unread
     counts count stories; pruning removes a cluster with one member left
   - screenshot of a clustered card

   Docs (README, CLAUDE.md, CHANGELOG) go with this step and with each step after it.

   **Done as:** `StoryCluster` in `App\Article\Entity` (the Doctrine mapping lists that directory; the services are in
   `App\Article\Cluster\`), with the coverage columns already, so step 5 needs no migration. Tokens use the title as
   the feed delivered it (`title_original` after translation), so phase 1 and the backfill compare the same text.
   Additions to the rules, all for precision (coordinator decision: a wrong merge is worse than a miss, recall comes
   back in step 4):
   - A lead of up to three words before the first colon is a rubric ("Ukraine-Krieg:"); one shared title word must lie
     outside it. A few German filler words joined the stop words.
   - Entity conflict: entity tokens come from the title as written (acronyms, camel case, numbers with two or more
     digits, capitalised words; in a German title, detected by umlauts or common German words, not the capital at the
     start, after a colon or full stop or in quotes, elsewhere it counts). When each title has an entity the other
     article does not mention, the pair does not match; in German titles only when they share at most two entities.
     No Dice bar overrides it: template negatives ("Russische Drohnen greifen Kiew/Odessa an") reach Dice 0.8.
   - Drift: a new member must match the story's first member (same rules, any source). Matching two other members
     was tried and dropped: CNBC's Buffett investing features matched several members and stayed in the story.
   - `MIN_DICE` 0.4. On the fixture (96 pairs: 40 same story, 56 different, incl. 19 written hard negatives:
     template headlines, city pairs, same team with another opponent, same company with another product): precision
     1.0, recall 0.525; `StorySimilarityFixtureTest` guards 1.0 and 0.5. English titles that open with different
     capitalised words ("Investor …" / "Billionaire …") no longer match; German pairs whose common nouns differ miss too.

   A match in an existing story wins over a better unclustered match. The badge is not a link yet (step 3). The
   unread list collapses too; the bookmarks keep every article. `app:cleanup` prunes through
   `ExpiredArticleRemoverInterface::pruneStories()`, because `App\Shared` may not depend on `App\Article`. Dev
   database, 7 days, 2688 articles: 99 stories, 271 articles in them. The Buffett story keeps 22 death reports, the
   investing features left it; Kiev/Kharkiv and Pistorius/air defence are gone; the Huang affair splits into three
   (English testimony, German coverage, the lawyer); Sachsen-Anhalt still gathers 8 election articles (one topic, not
   one event); one wrong pair seen (Le Monde's Buffett obituary with a MarketWatch finance column).

2. **Keep duplicates** — the deduplication described above (another source gets stored and linked, the same source
   gets dropped), `AiDeduplicationService` removed, alerts skip matches already made for the story, the Mercure
   `story-updated` event updates the badge, chat keeps one member per story.
   Tests:
   - integration: the same feed item from two sources gives two articles and one cluster; a repost by the same source
     is still dropped; one alert per story
   - functional test of the badge update

   **Done as:** `DeduplicationServiceInterface::forSource($sourceId, $urls)` returns a `SourceDuplicates` set per
   fetch: the stored URLs among the feed's items (one `IN` query, any source, instead of an entity per item) and, on
   first use, title (`COALESCE(title_original, title)`) and fingerprint of the source's newest 200 articles (one
   query). The same-source fingerprint is compared within those 200, not over all of the source's articles. Items
   stored during the fetch are remembered, so a feed that lists an item twice stores it once.
   `ArticleRepository::findRecentTitles`/`findByFingerprint`/`findByUrl` and `AiDeduplicationService` are gone.
   - Alerts: the check sits in `SendNotificationHandler` (before the AI evaluation) via
     `NotificationDispatchServiceInterface::hasStoryMatch()` → `NotificationLogRepository::existsForRuleInStory()`
     (a log row of the rule on another member, any delivery status), not in `ArticleCreatedSubscriber`: fetch
     messages for several sources sit in the `async` queue before the first member's `SendNotificationMessage`, so at
     event time the first match is not logged yet; the single `async` consumer handles the notifications in order.
     An earlier member that the AI severity check rejected leaves no log row, so a later member may still alert.
   - Mercure: `ArticleCreated::$joinedStory` (the clusterer returned a cluster when the article was stored) makes
     `ArticleCreatedMercureSubscriber` publish `story-updated` (`clusterId`, `sourceCount`, `articleCount`,
     `articleIds`) on `/articles` instead of `created`; no new topic, so the subscription stays as it is.
     `assets/ts/story-badge.ts` updates the badges of the story and adds one to a visible member's card that has none.
     A story whose card is not on the page gets no "N new" either. Covered by `StoryBadgeE2ETest` (Panther, real hub,
     an injected card) and a `MercureProtocolTest` case that every event type of the publisher is handled.
   - Chat: `BestStoryMembers` keeps the best-scoring member per story; `ArticleSearchTool` loads every hit and cuts
     to the limit after that.

   Dev fetch of all 18 sources: 845 items, 826 known URLs, 7 dropped as same-source duplicates, 12 new; 2 of them
   (ZDF heute) would have been dropped before as cross-source duplicates, both were stored and clustered (one joined
   a story of 2 sources, one formed a story with its partner).
3. **Coverage view and story read state** — `/stories/{id}` and the reader pane, `RuleBasedCoverageComparison`
   (timeline, sentiment spread, headlines with originals, wire-copy marker, unique keywords), "Mark story read",
   opening a card marks all members read, navigation and shortcut entries, `MobileLayoutTest` rows.
   Tests:
   - unit tests for the comparison
   - functional tests for the page and the read cascade
   - screenshots in desktop, mobile, light and dark

   **Done as:** `StoryController` (`/stories/{id}`, 404 for an unknown id) and `MarkStoryReadController`
   (`POST /stories/{id}/read`, CSRF `mark_story_read`) render through `StoryResponder`: the page
   (`story/show.html.twig`) or, for a script (`X-Requested-With`, `Vary` set), only `story/_story.html.twig`.
   `CoverageComparisonInterface`, `RuleBasedCoverageComparison` and the value objects `StoryCoverage`,
   `CoverageMember`, `SentimentSpread` sit in `App\Article\Cluster\`, not in Enrichment: the controller is in Article,
   and `LayerDependencyTest` forbids Article → Enrichment; step 5's `AiCoverageComparison` can still live in
   Enrichment and decorate the interface. `ArticleRepository::findStoryMembers($clusterId, $mutedFor)` orders by
   `COALESCE(published_at, fetched_at)` (a `HIDDEN` select, plain DQL); the comparison sorts again, so it does not
   rely on the caller. Choices the plan left open:
   - Offsets round down: "first", "+0 min" … "+59 min", "+1 h" … "+47 h", then days.
   - "Stresses" compares keywords lower-cased, in the first display language (the translation's keywords when there
     are any), and is empty when no other visible member has keywords (else every keyword would "stand out").
   - "Same text as" names the source of the earliest visible member with the same fingerprint; a muted wire source
     leaves its copies unmarked.
   - The header's first report and "Updated" come from the visible members (the story's own times when all are
     hidden); the "N hidden by your mute rules" note links to `/mute-rules`.
   - Read cascade: `mark-as-read.ts` adds `?story=1` when a story's article is opened (reader, title or "Original"
     link, `v`), not for the 2-second dwell; `ReadStateController` then calls `StoryReadMarkerInterface`
     (`App\User\Service`, entities rather than one `INSERT … SELECT`, because the mute rules are DQL). The page's
     members carry `data-article-id`/`data-story-id` and the card's `data-lang-*` parts, but not
     `[data-article-card]`, so j/k and the dwell timer skip them.
   - The badge is a link (`data-story-open`, 44px hit area below lg around the 24px chip); `article-reader.ts`
     shows the story in `#reader-pane` from 1280px (`data-reader-story`, Esc closes it), else it is a page. `s`
     opens the story of the current card (row in the shortcuts dialog).
   - A member's "Read" opens the reader inline below it (`assets/ts/story-page.ts`), also in the pane; "Mark story
     read" posts in the background, swaps the story and fires `story:read`, so the feed's card turns read too.
   - No table, so no `MobileLayoutTest` rows; the route maps to Feed in `NavigationExtension`.

   Known UX gap, not changed (ranking needs an owner decision): a story's card stays at its first member's place in
   the feed, later coverage does not lift it; the story page at least says "Updated". Decided and done in step 3b.

3b. **Lift on a new source** (owner decision 2026-12-03, see Decisions).

   **Done as:** `story_cluster.lifted_at` (nullable, hand-written migration). `StoryLift` (pure, `App\Article\Cluster\`)
   replays the members in id order (join order) and returns the latest report time of a member from a new source
   within `LIFT_WINDOW_HOURS` (24) of `first_seen_at`. It is recomputed rather than updated incrementally:
   `StoryClusterRepository::attach()` calls `relift()` after it recounts, so joining, forming and merging all go
   through it without a change to `RuleBasedStoryClusterer`; `app:cluster-articles` relifts every story in its window
   (dev, 7 days: 102 stories, 93 lifted). `ArticleRepository::findPaginated` sorts newest first by a hidden
   `CASE WHEN sc.liftedAt > COALESCE(a.publishedAt, a.fetchedAt) THEN sc.liftedAt ELSE … END` (a NULL lift fails the
   comparison; checked on SQLite) only where it shows one card per story, then score, then id (new tie-breaker, so
   pages do not overlap; the mood order got it too). The card keeps its own time and adds "new source <time>"
   (`data-card-lifted`) when the lift is later than that. Mercure: `story-updated` carries `lifted` (the article is
   the one the story is lifted to, `StoryLift::isLiftedBy`); `mercure-updates.ts` counts such a story once in the
   "N new" pill. Step 4: a member that joins through embeddings goes through `attach()` too, so it lifts the same way;
   a detached member must trigger `relift()`.
4. **Embedding refinement** — `StoryClusterRefiner` in `GenerateEmbeddingHandler` (PHP cosine, join and detach rules,
   only the configured model), `app:cluster-articles` also uses vectors.
   Tests:
   - unit tests with fixture vectors: join across languages, detach a false title match, ignore another model's vector
   - integration test that nothing changes without vectors

   **Done as:** `StoryClusterRefiner` (`App\Article\Cluster\`, interface `StoryClusterRefinerInterface`) runs in
   `GenerateEmbeddingHandler` after the vector is stored (the handler passes `EmbeddingServiceInterface::getModel()`;
   a failure is logged as a warning and the vector stays) and in `app:cluster-articles` after the rule pass (every
   article of the window, oldest first; reports joins and detaches). First the detach check (`StoryDetachRule`), then
   the join for an article outside a story: best candidate from another source within 48 h with a vector of the
   model, its story at most 7 days older (`RuleBasedStoryClusterer` constants), through `attach()` (counts, `relift()`)
   and `StoryUpdateAnnouncer` (the `story-updated` event of rule joins, now shared with
   `ArticleCreatedMercureSubscriber`). `StoryClusterRepository::detach()` recounts, sets the time span anew from the
   remaining members (`StoryCluster::respan()`) and relifts, or dissolves a story left with one member. A detached
   article cannot rejoin its story: it is below `MEMBER_SIMILARITY` to every member with a vector, which is below
   `JOIN_SIMILARITY` (a test checks the order of the constants, so no state is needed). Cosine in PHP
   (`StoryVector`: `json_decode` of the TEXT column, about four times faster than splitting it), candidates read with
   the DBAL query builder and mapped row by row (`StoryVectorRepository`, no pgvector operator).

   Calibration on the dev data of 2026-12-03 (`nvidia/nemotron-3.5-embed-1b:free`, 1736 vectors; pgvector queries in
   a scratch script, not committed). The model's cosines are low, so the planned 0.88 would never join:
   - pairs from different sources inside rule clusters (239): p5 0.40, p25 0.47, median 0.57, p90 0.70, min 0.35;
   - labelled pairs of `story-pairs.php` with vectors (32): same story (17) median 0.60, min 0.44; different (15)
     median 0.32, max 0.65 ("Steam Next Fest is canceled" / "Itch.io announces festival after Steam cancellation");
   - random pairs from different sources within 48 h (117,163): median 0.06, p99 0.23, p99.9 0.51;
   - nearest article from another source of each unclustered article (1549): median 0.29, p90 0.61, p99 0.74,
     max 0.94. Every sampled pair from 0.72 up reported the same event (about 20, for example 0.94 "Ford stellt Kölner
     Autoproduktion nach fast 100 Jahren ein" / "Ford stellt Autoproduktion in Deutschland ein", 0.77 "Google-Suche
     soll zum persönlichen Wissensagenten werden" / "Google reportedly plans to fundamentally shift Search with AI",
     0.74 "Amazon Ergo: Open-Weights-Modell" / "Amazon releases its first open-weight model, Ergo"); between 0.70 and
     0.72 one of about ten was doubtful (0.72 "US-Gericht setzt geplante Hinrichtung in Texas aus" / "the justice
     finally authorizes the execution"), at 0.66 the first wrong one ("Ford ferme son usine de Cologne" / "Tragedy
     with many files"). **Join: 0.72.** A dry run over the 902 vector articles of the last 48 h (rolled back) joined
     11, all the same event.
   - Detach: of 73 rule members with vectors, 0.5/0.6 would have removed 5, only one a false title match ("I found
     three magic beans … Warren Buffett would approve" in the Buffett obituary story, 0.49 to the first member);
     the others were obituaries and match reports at 0.41–0.50. Real same-story pairs reach down to 0.44 (Alicia
     Keys / Super Bowl), so the two overlap. **Detach: below 0.40 to the first member and below 0.45 to every other**;
     it removes nothing in the current dev data and only takes clear misfits.

   Performance (the newest 100 articles, ~1250 candidates each, 31 MB of vector text): median 330 ms, p90 495 ms,
   peak memory 14 MB without Xdebug (the production image has none); 286 / 415 ms with opcache JIT; 454 / 617 ms in
   the dev container with Xdebug. Of a call, the transfer takes 60–140 ms, `json_decode` ~110 ms, the loops ~40 ms.
   The first version (DQL hydration, `explode` + `floatval`) took a median of 817 ms. `app:cluster-articles` needs
   roughly as many of these calls as the window has vector articles (7 days: ~1700, 10–15 minutes).
5. **AI coverage comparison** — `AiCoverageComparison` decorator plus quality gate, `app:compare-coverage` in the
   maintenance schedule every 10 minutes (`--max-queue-depth`, marks `coverage_requested_at` before dispatching like
   #253, daily cap), `CompareCoverageMessage` on `async_background`, the "stresses / leaves out" panel on the story
   page, a `COVERAGE_DAILY_LIMIT` setting.
   Tests:
   - unit tests for the gate and the fallback when the model fails
   - integration: no job is queued without a key; the cap holds; regeneration only after +2 sources

   **Done as:** `AiCoverageComparison` (`App\Enrichment\Coverage\`) decorates `CoverageComparisonInterface` and only
   reads: a well-formed `coverage_text` (`CoverageText::fromStored()`) adds `StoryCoverage::$overview` and a
   `CoverageNote` (stresses, omits) to each visible member; anything else leaves the rule-based comparison. The text is
   written by `CompareCoverageHandler` (`CompareCoverageMessage` on `async_background`): it checks the story again
   (`CoverageCriteria::needsText()`), sends all members (mute rules apply when a reader sees the page) to
   `AiCoverageWriter`, one call through the failover chain on `ai.platform.app` with model `openrouter/free`.
   `CoveragePrompt` sends the first report of each source first, at most 12 articles (`Article <id>: source, time`,
   headline, summary or the start of the text, 400 characters, keywords) and asks for JSON in the first display
   language. `CoverageQualityGate` (pure) accepts a JSON object (a code fence is tolerated) with an overview of 1–600
   characters, sources whose `article_id` (a number, or "123", "[123]", "#123": the paid fallback answered "[17945]"
   on the first try) is a member that was sent, each once, notes of at most 300 characters and notes for at least 2
   sources. Accepted and rejected answers go to `ModelQualityTracker` (category `enrichment`); a failed call or a
   rejection stores nothing and the job does not throw (a retry would be another call). On success
   `StoryCluster::storeCoverage()` sets `coverage_text` (with the model), `coverage_source_count` and increments
   `coverage_runs` (new column, SMALLINT default 0, hand-written migration). `app:compare-coverage` (every 10 minutes,
   `--limit=3 --max-queue-depth=20`, only scheduled with an AI endpoint, and queues nothing without one) asks
   `StoryClusterRepository::findCoverageCandidates()`: 3+ sources, `last_seen_at` within 24 h, no text or 2 more
   sources than at the last one, fewer than 3 runs, not requested in the last 30 minutes; never-requested first
   (portable `CASE` instead of `NULLS FIRST`), then most sources. `CoverageDispatcher` marks
   `coverage_requested_at`, counts the jobs and then queues them. The daily cap counts **jobs** in `shared_state.cache`
   (`DailyCoverageBudget`, key per day): counting stories with `coverage_requested_at` today would miss a story's
   second request on the same day (a retry 30 minutes after a failed call, an update after 2 new sources).
   `COVERAGE_DAILY_LIMIT` (default 40) is a setting (System section; 0 turns comparisons off). The story page shows an
   "Overview" box under the header and "Stresses"/"Leaves out" per member (`data-story-overview`,
   `data-coverage-stresses`, `data-coverage-omits`), each with an "AI" badge; the AI's "Stresses" replaces the keyword
   line. Dev data: with every free model cooling down, the paid fallback wrote the Buffett story (9 sources) and the
   Nvidia hearing (7 sources) in 2–3 s each; the hearing's notes name what each outlet leaves out (Teter's testimony,
   the affair, the chip diversion) — see `docs/screenshots/story-ai-coverage.png`.
6. **Daily briefing** — `DigestConfig::$kind` and `DigestLog::$stories` (migration), story-based selection with
   sections and mute rules, AI text with citations and the rule-based text, plain digests grouped by story,
   `/briefing` (latest briefing plus archive, "Set up daily briefing" creates a config: daily 07:00, all categories,
   15 stories), a navigation entry.
   Tests:
   - integration test of section assembly with and without AI, mute rules applied, archive after article retention
   - screenshots of the briefing and the archive
7. **MCP, feeds and wrap-up** — `get_story`, the new fields on `latest_articles` and `get_article`, `kind` on
   `latest_digest`, `na:sources` in the Atom and JSON feeds (`AtomSchema` still valid), `docs/mcp.md` session,
   PITCH row, README feature audit.
   Tests: `McpServerTest` cases for `get_story`; a feed schema test.

## Out of scope

- A coverage bonus in `ScoringService`: it would change the ranking of every list and the score tooltip, so it needs
  an owner decision and gets its own issue.
- Email delivery of the briefing (the Notifier transport stays the delivery path), audio briefings.
- Story grouping in search results and in reader apps (virtual "stories" labels).
- Hand edits to clusters (split or merge in the UI), story-level bookmarks.
- Recovering the duplicates dropped before step 2.
