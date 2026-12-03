# Package 10: mute rules

Chosen by the product-owner agent on 2026-12-03 as the next package that needs no owner decision (shortlist item 5 of
the analysis; `PITCH.md` lists "no mute rules" under "Where it lags"). Personas: Mia (migrating from another reader,
expects mute rules) and Clara (calm news, wants topics gone). Muted articles are hidden, never deleted, and still
reach alerts, digests and chat.

## Step 1: rules and filtering (done)

- `App\User\Entity\MuteRule` (table `mute_rule`): per user, exactly one of keyword, source or category. Source and
  category rules go with their source or category (`ON DELETE CASCADE`).
- A keyword matches inside the title or the summary, case-insensitive, also inside words (like the alert keywords).
  It is stored in lower case; `%` and `_` are refused because the filter uses `LIKE`.
- The filter is one DQL `NOT EXISTS` (`MuteRuleRepository::notMutedCondition()`), portable to the standalone app's SQLite
  (SQLite's `LOWER` only folds ASCII). Dashboard (`findPaginated`), unread counts per category and search results
  leave muted articles out.
- Page `/mute-rules` (sidebar group Automate): add a rule, list and delete rules, empty state, CSRF on every form.
- Acceptance: unit tests for the entity and controllers, an integration test for the filter on PostgreSQL,
  `MobileLayoutTest` covers the page, screenshots on desktop and mobile.

## Step 2: mute from the article card (done)

- The card's overflow offers "Mute source" and "Mute category"; the card leaves the feed in place (htmx) and a toast
  offers undo (deletes the rule again).
- Done as `MuteFromArticleController` (`POST /articles/{id}/mute/{kind}`): the toast names the rule's target, the script
  hides every card on the page that matches it (not only the clicked one) and Undo brings them back; focus moves to Undo
  and back to the first restored card.

## Step 3: muted view (done)

- A "Muted" entry on the rules page lists the articles that the rules hide in the last days, with the rule that hid
  each, so a too broad keyword shows up.
- Done as the section "Hidden in the last 7 days" below the rules (latest 50, by fetch time). The query is
  `MuteRuleRepository::mutedCondition()`; `MuteRule::firstMatching()` names the rule in PHP.

## Step 4: wrap-up (done)

- `PITCH.md` "Where it lags" and the comparison: PWA, keyboard navigation, own LLM endpoint and mute rules have
  shipped.
- Not planned: regular expressions (backtracking cost, no portable SQL) and AI-judged mute rules (an AI call per
  article and user); both can come back if users ask.
