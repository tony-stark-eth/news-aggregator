# Package 14: Reader apps (Fever and Google Reader API)

Chosen on 2026-12-03 after package 13 as the next shortlist item that needs no owner decision (item 10 of section 4.3
in `docs/research/competitor-analysis-2026-12.md`, marked [A]). People keep the reader app they like (Reeder,
NetNewsWire, Read You, Capy Reader, FeedMe, NewsFlash, Fiery Feeds, ReadKit) and get the aggregator's sources, AI
summaries and read and starred state in sync. FreshRSS, Miniflux, CommaFeed and Glean ship both APIs; Fusion #231 and
#236 ask for them. Item 7 (story clusters) changes deduplication in the core pipeline and stays for later; item 8
(briefing) is better after item 7.

## Decisions

- **Two APIs, Fever first.** Fever is one endpoint with a dozen calls and is enough for Reeder, Unread, Fiery Feeds,
  ReadKit and Read You. The Google Reader subset (ClientLogin, subscriptions, tags, streams, edit-tag) follows for
  NetNewsWire, Capy Reader, FeedMe and NewsFlash.
- **Credentials are API tokens.** The app's sign-in asks for a server, a user name and a password: the user name is the
  account's email, the password a new API token. Fever clients send `api_key = md5("email:password")`, which the
  server cannot compute from a token hash, so an API token issued for reader apps also stores that Fever key (column
  `api_token.fever_key`, md5 of a 160-bit random secret, unique). Google Reader's ClientLogin takes the token as
  password and returns it as `Auth`; later requests send `Authorization: GoogleLogin auth=<token>` and go through the
  same `ApiTokenHandler`.
- **Mapping.** Categories are Fever groups and Google Reader labels (`user/-/label/<name>`), sources are feeds and
  subscriptions (`feed/<id>`), articles are items, bookmarks are saved/starred (`user/-/state/com.google/starred`),
  `UserArticleRead` is read (`…/state/com.google/read`). Item ids are article ids. The item's HTML is the full text
  when fetched, else the content, with the AI summary on top.
- **Scope.** The token user's view: mute rules hide articles like in the feeds. Writes are read and saved state only;
  subscribing, renaming and deleting feeds stay on `/sources` (the API answers those with an error).
- **Firewalls.** `^/fever` and `^/greader` are stateless like `feeds` and `mcp`. Fever authenticates in its own
  authenticator (the key is a POST field, not a header); Google Reader reuses `ApiTokenHandler` with a header
  extractor for `GoogleLogin auth=`.

## Steps

1. **Fever API** (done) — `api_token.fever_key` (migration), `/fever/?api` with `groups`, `feeds`, `favicons` (empty),
   `items` (`since_id`, `max_id`, `with_ids`, 50 per call), `links` (empty), `unread_item_ids`, `saved_item_ids`,
   `mark=item|feed|group` (`as=read|unread|saved|unsaved`, `before`). "Reader apps" section on `/api-tokens` that
   issues a token and shows server, user name and password once. Integration test replaying a client's sequence
   (auth, groups, feeds, unread ids, items with_ids, mark read, mark saved). README section "Reader apps".
   Done as: the key hashes the email as shown, not lower-cased (FreshRSS, Miniflux and Read You hash the user name as
   typed); `before` compares with `fetched_at`; the AI summary goes on top only when the AI wrote it; a missing key is
   answered by the controller (path public in access_control), since an entry point's answer to a denial ends as 403.
   Open: `with_ids` without a valid id returns the newest 50.
2. **Google Reader API, read** (done) — `/greader/accounts/ClientLogin`, `/greader/reader/api/0/{token,user-info,
   subscription/list,tag/list,unread-count,stream/items/ids,stream/items/contents,stream/contents}` with the stream
   ids above (`user/-/state/com.google/reading-list`, `read`, `starred`, `feed/<id>`, `user/-/label/<name>`) and the
   parameters `n`, `c` (continuation), `xt`, `it`, `ot`, `r`. Item ids in the long form
   (`tag:google.com,2005:reader/item/<16 hex>`) and as decimal.
   Done as: the firewall `greader` covers all of `^/greader` (ClientLogin is `PUBLIC_ACCESS` in it, so it is
   stateless too) and also takes `Bearer`; ClientLogin goes through `ApiTokenHandler` (any API token, last use
   recorded). A label is the source's category (as in `subscription/list`), not the article's own. `ot`/`nt` are
   inclusive; `n` is capped at 10000 for ids and 1000 for contents (`stream/items/contents` reads at most 1000 ids);
   `stream/contents` without a stream is the reading list, `stream/items/ids` without `s` is a 400. A bare 16-digit
   id is always hex. `unread-count` lists only feeds and labels with unread articles (the reading list always);
   `tag/list` lists every category like Fever's groups. Items have no `author` (articles store none).
   `FeverItemHtml` became `App\ReaderApi\ItemHtml`.
3. **Google Reader API, write** (done) — `edit-tag` (`a`/`r` read and starred, several `i`), `mark-all-as-read` (`s`,
   `ts`). Answers `OK`. Recorded request sequences of NetNewsWire and Read You as integration tests.
   Done as: `T` is required. Both clients send it on every write: NetNewsWire (`ReaderAPICaller.swift`,
   `updateStateToEntries`) posts `T=<token>&i=<long id>…&a|r=<state>`, fetches `/token` again and retries once on a
   401 or 403; Read You (`GoogleReaderAPI.kt`, `postRequest`) appends `T` to every form after re-authenticating and
   retries after a 401, but keeps the body of `/token` with its line break, so `T` is trimmed (`ActionTokenGuard`).
   Miniflux ignores `T`, FreshRSS checks it. The sequences in `tests/Functional/ReaderApi/GoogleReaderWriteTest.php`
   follow those two files (NetNewsWire: form login, long hex ids in batches of up to 1000; Read You:
   `?output=json`, decimal ids in batches of 500, `T` last). Neither app calls `mark-all-as-read` (both mark read
   item by item through `edit-tag`); Read You has a wrapper with `s` and `ts`, which the test uses. `ts` below 1e11
   is read as seconds, else as microseconds; a `ts` that is no number is a 400. `edit-tag` writes only to articles
   the user sees (mute rules apply, unknown ids are skipped) and applies `r` before `a`; `kept-unread` in `a` means
   unread, in `r` nothing. `mark-all-as-read` ignores mute rules like Fever's feed and group marks; a label matches
   the category name. The bookmark repository got `flush()` for the one flush per batch.
4. **Docs and checks** (done) — `docs/reader-apps.md` (setup per app, what syncs), `PITCH.md` row, screenshots of the
   section and of one real client if one can be run here (Read You or NewsFlash under Linux).
   Done as: `docs/reader-apps.md` (sign-in, app table, what syncs, curl checks), PITCH row and "Where it lags".
   No real client screenshot: none runs here without installing a desktop app on the host; the functional tests
   replay NetNewsWire's and Read You's requests instead. Package 14 complete.

## Out of scope

- Subscribing, renaming or deleting feeds from the app (`subscription/edit`, `quickadd`, `rename-tag`, `disable-tag`).
- Favicons (Fever's `favicons` and Google Reader's icon URLs) until sources store one.
- OAuth, Fever's "hot links" and "sparks".
