# Reader apps

The aggregator speaks two sync APIs, so you can keep the reader app you like and still get its sources, AI summaries,
read state and bookmarks:

| API | Server URL | Apps |
|---|---|---|
| Fever | `https://<your host>/fever/` | Reeder Classic, Unread, Fiery Feeds, ReadKit, Read You |
| Google Reader (the subset FreshRSS and Miniflux serve) | `https://<your host>/greader` | NetNewsWire, Capy Reader, FeedMe, NewsFlash, Read You |

## Sign-in

1. Open **API tokens** in the sidebar and press **Create a token and show the sign-in** under **Reader apps**.
2. The page shows, once: both server URLs, your user name (the account's email) and a new token as the password. Copy
   the password now; only a hash of it is stored.
3. In the app, add an account of the type below and enter the server URL, the user name and the password.

To stop an app from syncing, revoke its token ("Reader app") on the same page.

| App | Platform | Account type | Server URL |
|---|---|---|---|
| Reeder Classic | iOS, macOS | Fever | `/fever/` |
| Unread | iOS | Fever | `/fever/` |
| Fiery Feeds | iOS, macOS | Fever | `/fever/` |
| ReadKit | macOS, iOS | Fever | `/fever/` |
| Read You | Android | Fever, or FreshRSS / Google Reader API | `/fever/` or `/greader` |
| NetNewsWire | macOS, iOS | FreshRSS | `/greader` |
| Capy Reader | Android | FreshRSS / Reader API | `/greader` |
| FeedMe | Android | FreshRSS | `/greader` |
| NewsFlash | Linux | FreshRSS / Google Reader API | `/greader` |

Notes:

- **Fever** sends `md5("<user name>:<password>")`, so the user name must be the email exactly as the page shows it,
  including upper and lower case. Only tokens from **Reader apps** carry the Fever key; other API tokens work with the
  Google Reader API but not with Fever.
- **Google Reader** apps sign in at `/greader/accounts/ClientLogin` and send the token in every request
  (`Authorization: GoogleLogin auth=…`). Any of your API tokens works there.
- iOS and macOS apps need a certificate they trust. A self-signed certificate (the dev stack's) is refused; use a
  public host name with Caddy's automatic HTTPS or your own trusted CA.

## What syncs

| | Fever | Google Reader |
|---|---|---|
| Sources | Feeds (read only) | Subscriptions `feed/<id>` (read only) |
| Categories | Groups | Labels `user/-/label/<category>` (a source's category) |
| Articles | Items, 50 per call | Streams with continuation, up to 1000 per call |
| Read and unread | Both ways | Both ways (`edit-tag`) |
| Bookmarks | Saved, both ways | Starred, both ways |
| Mark a feed, category or everything read | Yes (`before`) | Yes (`mark-all-as-read`, `ts`) |
| Article text | AI summary on top (when the AI wrote it), then the full text, the feed's content or the text | Same |
| Mute rules | Muted articles are hidden | Same |

Not synced: subscribing, renaming or deleting sources (do that on **Sources**; the Google Reader endpoints for it
answer 400), labels on single articles, favicons, Fever's "hot links" and "sparks".

## Checking a server by hand

```bash
# Fever: auth 1 means the key matches
curl -s -X POST 'https://news.example/fever/?api' \
  --data-urlencode "api_key=$(printf '%s' 'you@example.com:na_…' | md5sum | cut -d' ' -f1)"

# Google Reader: log in, then list subscriptions
AUTH=$(curl -s https://news.example/greader/accounts/ClientLogin \
  --data-urlencode Email=you@example.com --data-urlencode Passwd=na_… | sed -n 's/^Auth=//p')
curl -s -H "Authorization: GoogleLogin auth=$AUTH" \
  'https://news.example/greader/reader/api/0/subscription/list?output=json'
```

The request sequences the tests replay come from the clients' sources: NetNewsWire (`ReaderAPICaller.swift`) and Read
You (`GoogleReaderAPI.kt`) in `tests/Functional/ReaderApi/GoogleReaderWriteTest.php`, a Fever client in
`tests/Functional/ReaderApi/`.
