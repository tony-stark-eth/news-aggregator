# Assistants over MCP

`/mcp` is a [Model Context Protocol](https://modelcontextprotocol.io) server (streamable HTTP). An assistant connected
to it answers questions from your feeds, reads articles, bookmarks them, marks them read and sets up alert rules. The
tools are listed in the README section "Assistants (MCP)"; this page shows how to connect and what a session looks
like on the wire.

## Connect

On **API tokens** (`/api-tokens`), **Connect an assistant** → **Create a token and show the setup** issues a token
named "MCP" and shows, once:

- the Claude Code command (`claude mcp add --transport http news <url>/mcp --header "Authorization: Bearer na_…"`),
- the block for Claude Desktop's `claude_desktop_config.json` (through [`mcp-remote`](https://www.npmjs.com/package/mcp-remote),
  which needs Node.js; the token sits in `env`),
- URL, transport and header for any other client.

![Connect an assistant on /api-tokens](screenshots/mcp-connect-assistant.png)

Only a hash of the token is stored, so the setup cannot be shown again; create another token instead and revoke the
old one in the list below. Any API token works, also one made with **New token**.

The server needs a token on every request: without one it answers 401 with `WWW-Authenticate: Bearer`, an unknown one
401 as well. Requests carry the token only in the `Authorization` header; the `?access_token=` of the feeds is not
accepted here.

## A recorded session

Recorded with curl against the dev stack on 2026-12-03 (`Accept: application/json, text/event-stream`,
`Content-Type: application/json`, the token as Bearer header; long texts shortened with `…`). An assistant does the
same: it initializes, lists the tools and calls them.

**Initialize.** The answer carries the session id in the header `Mcp-Session-Id`; every later request sends it back.

```json
→ {"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"curl","version":"1"}}}
← {"jsonrpc":"2.0","id":1,"result":{"protocolVersion":"2025-06-18","serverInfo":{"name":"news-aggregator","version":"1.0.0",…},"instructions":"Tools over the user's news feeds. Use search_articles for topics and events, latest_articles for what is new …",…}}
→ {"jsonrpc":"2.0","method":"notifications/initialized"}
```

**List the tools.**

```json
→ {"jsonrpc":"2.0","id":2,"method":"tools/list"}
← nine tools: recent_alert_matches, list_alert_rules, create_alert_rule, bookmark_article, mark_read,
  search_articles, latest_articles, get_article, latest_digest (each with title, description, input schema and hints
  such as readOnlyHint)
```

**"What did my feeds say about the climate this week?"** The assistant searches; every hit has the id it needs for the
next call.

```json
→ {"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"search_articles","arguments":{"query":"climate","days":7,"limit":2}}}
← [{"id":1075,"title":"Why a New Climate Study Doesn't Expose a \"Big CO2 Lie\"","source":"ZDF heute","category":"science",
    "published":"2026-03-28T18:41:00+00:00","url":"https://www.zdfheute.de/wissen/klimawandel-studie-eis-antarktis-co2-faktencheck-100.html",
    "summary":"Eine neue Klimastudie, die Eisbohrkerne aus der Antarktis analysiert, …","keywords":["CO2","Antarctic ice","climate change","skeptics","researchers"],
    "sentiment":0.1,"match":"keyword"},
   {"id":1006,"title":"Climate Protection Debate","source":"ZDF heute","category":"politics",…,"sentiment":0,"match":"keyword"}]
```

(The text of a tool result arrives as `result.content[0].text`; it is shown unwrapped here.)

**"Save the first one."** Bookmarking is a state, not a toggle: a retry changes nothing and says so.

```json
→ {"jsonrpc":"2.0","id":7,"method":"tools/call","params":{"name":"bookmark_article","arguments":{"id":1075}}}
← {"id":1075,"title":"Why a New Climate Study Doesn't Expose a \"Big CO2 Lie\"","bookmarked":true,"changed":true}
→ the same call again
← {"id":1075,"title":"Why a New Climate Study Doesn't Expose a \"Big CO2 Lie\"","bookmarked":true,"changed":false}
```

**"What is in my latest digest?"** Digests come back as Markdown with a link into the app.

```markdown
→ {"jsonrpc":"2.0","id":5,"method":"tools/call","params":{"name":"latest_digest","arguments":{}}}
← # Daily Tech Digest

  Generated 2026-12-03T08:02:11+00:00 from 10 articles: https://localhost:8443/digests/log/16

  Here's a concise editorial digest of the provided news articles, grouped by category:

  ## Tech
  …
```

**Errors the assistant should see** come back as a tool result with `isError`, so it can correct itself:

```json
→ {"jsonrpc":"2.0","id":9,"method":"tools/call","params":{"name":"get_article","arguments":{"id":999999}}}
← {"jsonrpc":"2.0","id":9,"result":{"content":[{"type":"text","text":"There is no article with id 999999."}],"isError":true}}
```

Arguments outside a tool's schema (a `limit` of 500, a severity of 11) are refused before the tool runs, with JSON-RPC
error -32602 and the violations in `data.validation_errors`.

## What the assistant can and cannot do

- It sees what you see: your mute rules apply to `search_articles` and `latest_articles`; alerts, digests and
  `get_article` ignore them, as in the app.
- Reading never marks an article read; only `mark_read` does.
- Writes touch only your own bookmarks, read marks and alert rules. Sources, settings and other users' data stay out
  of reach.
- The standalone app has no MCP server: it opens no network port.
