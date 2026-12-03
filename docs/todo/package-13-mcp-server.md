# Package 13: MCP server

Chosen on 2026-12-03 after package 11 as the next shortlist item that needs no owner decision (item 12 of section 4.3
in `docs/research/competitor-analysis-2026-12.md`, marked [A]; items 7 story clusters, 8 briefing and 10 Google Reader
API are larger or depend on more). Users ask an assistant (Claude Desktop, Claude Code, any MCP client) "what did my
feeds say about X this week", read an article, bookmark it or set up an alert without opening the app. NewsBlur,
Readwise, Oksskolten, zenfeed and Folo ship one. Its dependencies are merged: per-user API tokens (package 11) and the
hybrid search of the chat (`ArticleSearchTool`).

## Decisions

- **Library:** `symfony/mcp-bundle` 0.15 (official `mcp/sdk`), the same release line as the installed `symfony/ai-*`
  0.15 packages. Tools are services with `#[McpTool]`.
- **Transport:** streamable HTTP at `/mcp`, no stdio: the app runs in containers and on other hosts, and every MCP
  client of note speaks HTTP. The route sits under a stateless firewall that reuses the `access_token` authenticator
  and `ApiTokenHandler` of `feeds` (Bearer header only; no query token, clients send headers).
- **Scope:** the token user's view. Mute rules apply to article lists like in the feeds; alerts, digests and chat
  ignore them as elsewhere. Writes are limited to the user's own state (bookmarks, read state, alert rules); sources and
  settings stay admin pages.
- **Output:** tools return compact JSON (id, title, source, published, url, summary, keywords, sentiment) so the
  assistant can cite and follow up with `get_article`.

## Steps

1. **Read tools** (done) — bundle, firewall `mcp`, tools `search_articles` (reuses `ArticleSearchTool`, hybrid search),
   `latest_articles` (category, unread only, bookmarked only, limit), `get_article` (full text or summary, marks
   nothing). Integration test that calls each tool over HTTP with a token (initialize, tools/list, tools/call) and
   gets 401 without one. README section "Assistants (MCP)" with the config for Claude Code
   (`claude mcp add --transport http`) and Claude Desktop.
2. **Write tools** (done) — `bookmark_article`, `mark_read`, `list_alert_rules`, `create_alert_rule` (keyword rules; AI
   rules with the same validation as the form). Tests for ownership (another user's article state, rule ids).
   Done as: `bookmark_article` sets a state (`bookmarked=false` removes) instead of toggling, so a retry changes
   nothing; `mark_read` takes up to 50 ids; `create_alert_rule` requires keywords (a rule without them never matches)
   and refuses a duplicate name of the same user. `AlertRuleInput` now validates the form too (severity 1–10,
   cooldown ≥ 1, which the server did not check before). The web pages `/alerts` still list every user's rules (the
   whole app is admin only); the tools stay with the caller's own.
3. **Alerts and digests** (done) — `recent_alert_matches` and `latest_digest` (Markdown), the same data as the Atom feeds of
   package 11 step 4. Done as: `recent_alert_matches` returns JSON like the other lists (rule, delivery status, AI
   severity and explanation, the article's brief); `latest_digest` takes an optional digest name and returns the
   digest's Markdown with a heading, the generation time and the link to `/digests/log/{id}`.
4. **Connect page and docs** (done) — "Connect an assistant" on `/api-tokens`: issues a token named "MCP" and shows the URL
   and copy-ready snippets once, like the Subscribe menu. A recorded session in `docs/mcp.md`, `PITCH.md` row,
   screenshots.
   Done as: a card on `/api-tokens` above "New token" (not a dropdown: the page is about tokens), htmx answer with
   the Claude Code command, the Claude Desktop block and URL/transport/header; the session in `docs/mcp.md` was
   recorded with curl on the dev stack (no alert rule data in it, they are personal).

## Out of scope

- stdio transport and the standalone app (no network listener in php-wasm).
- Prompts and resources beyond what clients use today; OAuth (tokens are enough for a self-hosted single household).
