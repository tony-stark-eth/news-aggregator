# Package 11: outgoing feeds and JSON

Chosen on 2026-12-03 after package 10 as the next shortlist item that needs no owner decision (item 6 of section 4.3
in `docs/research/competitor-analysis-2026-12.md`, marked [A]). Users subscribe to the enriched stream (their feed,
a category, bookmarks, alert matches, digests) from any reader, or embed a JSON list of the latest articles in a dashboard such
as Glance or Homepage, without leaving their tools. Per-user API tokens are the enabler that the Google Reader API
(item 10) and an MCP server (item 12) will reuse.

## Step 1: API tokens and the first JSON feed (done)

- `App\User\Entity\ApiToken` (table `api_token`): per user, a name, the SHA-256 hash of the token (never the token),
  a short prefix to recognise it, created and last-used times. A token is `na_` plus 40 hex characters, shown once.
- Page `/api-tokens` (sidebar group System): create a token with a name, see it once, list and revoke tokens.
- Firewall `feeds` for `^/feeds/`: stateless, Symfony's `access_token` authenticator with the header
  (`Authorization: Bearer`) and the query string (`?access_token=`, for feed readers that cannot send headers);
  `ApiTokenHandler` looks the hash up and records the last use (at most every five minutes).
- `GET /feeds/articles.json`: JSON Feed 1.1 of the token user's feed in the dashboard's order (newest first, mute
  rules apply), `?category=<slug>` for one category, `?limit=` 1–100 (default 30). Each item carries the AI summary, keywords as tags and an `_news_aggregator`
  extension (source, category, score, sentiment).
- Acceptance: unit tests for the entity, the handler and the feed builder; functional tests for the page, the
  firewall (no token, a wrong token, a revoked token, header and query string) and the feed; screenshots.

## Step 2: Atom feeds (done)

- `/feeds/articles.atom` (same `?category=`) and `/feeds/bookmarks.atom` with the same items; validated against
  the Atom schema (RFC 4287 RELAX NG, `tests/Support/Schema/atom.rng`) in unit and functional tests.
- One `ArticleFeedController` serves `{articles,bookmarks}.{json,atom}`, so `/feeds/bookmarks.json` came along.

## Step 3: subscribe UI (done)

- A "Subscribe" menu in the dashboard toolbar (all articles, the current category, or the bookmarks view). Tokens
  are stored as hashes, so "a chosen token" cannot fill in a URL: the menu issues a token named after the view
  ("Feed: Tech") and shows its Atom and JSON URLs once. README: "Subscribe from the feed" and a Glance snippet
  (`rss` widget for Atom, `custom-api` for the JSON Feed).

## Step 4: alerts and digests, wrap-up (done)

- `/feeds/alerts.atom` (alert matches) and `/feeds/digests.atom` (generated digests).
- `PITCH.md`: comparison row for outgoing feeds; "Where it lags" unchanged otherwise.
- Done: `AlertFeedController` and `DigestFeedController` (Atom only; the token user's rules and digest configurations,
  newest first, `?limit=`), `AlertAtomFeedBuilder` and `DigestAtomFeedBuilder` on the shared
  `App\Shared\Feed\AtomDocument`; the Subscribe menu became `api_token/_subscribe_menu.html.twig` and also sits on
  `/alerts` and `/digests` (`feed=alerts|digests`, no JSON URL).
