# Session Checkpoint

*Read this before reading anything else. If it covers current state, skip BUILD-LOG.*

---

## Where We Stopped

*Updated 2026-12-01, during package 2 (#248 merged, #249 in PR).*

Claude leads development autonomously since 2026-12-01 (PRs and merges without asking; the user contributes ideas). Rollback tag before this phase: `pre-upgrade-2026-12-01`.

**Done**

- Package 1 merged: #245 — Symfony 8.0 → 8.2, Doctrine, PHPUnit 13.4, PHPStan 2.3, Rector 2.9, ECS 13.3, Infection 0.35, mercure-bundle 0.7, readability.php 4, Loupe 1.1. Dependabot #244 closed as superseded.
- Local dev image rebuilt from the current base: PHP 8.4.28, FrankenPHP 1.14, Mercure hub 1.1 (runs with `protocol_version_compatibility 8`, hub named `default`).
- Competitor analysis written: `docs/research/competitor-analysis-2026-12.md` — **untracked, not committed yet**. Contains a ranked shortlist of 15 features and five personas.

**Uncommitted local files that are not Claude's**: `.claude/handoff/REVIEW-FEEDBACK.md` (modified) and `docs/screenshots/*.png` (untracked). Never stage them; stage by explicit path only.

---

## What Was Decided

Package order (one PR each, CI green, browser check, then merge; strictly one after the other):

1. ~~Symfony 8.2 and tooling~~ — done (#245).
2. Small fixes found during package 1, before the AI upgrade (do them in this order):
   - ~~#248 search reindex memory~~ — merged (#251).
   - #249 one search index for web container and workers — PR open/merged: `loupe_data` mounted in all workers (dev and prod), production image ships `/app/var/loupe` owned by `www-data` (the volume was root-owned and unwritable), workers run with `memory_limit=512M` and `--memory-limit=256M`, compose regression test in `tests/Unit/Infrastructure/`.
   - #250 nothing consumes `scheduler_maintenance` (cleanup, daily reindex, embedding and sentiment backfills never ran; production does not consume `scheduler_fetch` either). Also: cleanup deletes via DBAL, so deleted articles stay in the search index; the index already holds a few stale documents. **User decision 2026-12-01: keep the old articles on the local instance — raise the local retention (articles and logs, e.g. `RETENTION_ARTICLES=3650` in `.env.local` or via the Settings page; check for a DB override first) BEFORE the maintenance consumer runs locally for the first time.** The project default stays 90/30 days.
   - #246 Mercure: workers publish to `https://php/...` and get no response (the web container uses `http://php/...`, which works); `MERCURE_PUBLIC_URL` breaks when `SERVER_NAME` is a list; then move hub and bundle to protocol 1.0 (Caddyfile `issuer` block as in dunglas/symfony-docker, bundle `jwt.claims` iss/sub/client_id, browser `?match=` instead of `?topic=`).
3. `symfony/ai-*` 0.6 → 0.15 (pinned to `^0.6.0` for now; `symfony/ai-chat` is marked abandoned). Include #247: both free OpenRouter embedding models return 404.
4. PHP 8.5, pin the FrankenPHP base image (the floating `1-php8.4` tag caused the hub 1.x surprise), GitHub Actions bumps (Dependabot #16–#19, #232).
5. Product-owner agent with the five personas from the analysis; commit the analysis; update PITCH.md claims that no longer hold (section 7 of the analysis).
6. UX audit with Playwright per persona (desktop and mobile), then a design direction shown to the user as a preview with 2–3 variants — the one point where the user's opinion is asked — then redesign in stages (tokens/theme, article card, navigation, mobile), each PR with before/after screenshots.
7. Features from the shortlist; small independent starters: PWA, keyboard shortcuts, feed discovery, multi-arch image. Later: own LLM endpoint (Ollama/OpenAI-compatible), outgoing feeds with API tokens, story clustering, Google-Reader-compatible API.

User ideas placed in the roadmap: UX/UI redesign (step 6); Tauri 2 + WebAssembly as a client option — note it in epic #230 as an alternative to Perry, after PWA and the sync API.

Working rules agreed with the user: plan first, small packages that can be verified alone and visually; use the home plugins (`request_compact` after each package, subagents for mechanical loops, home-sparen Playwright); a 10-minute cron in the session checks for idle or stuck subagents.

---

## Still Open

- Unrelated findings from package 1, no issue yet: worker containers always show "unhealthy" (they inherit the Caddy healthcheck); functional tests leave sources behind in `app_test` (710 rows, makes `make test` run out of memory locally); `phpstan.neon` has two `ignoreErrors` entries although CLAUDE.md forbids them; 143 PHPUnit notices about mocks without expectations; Tailwind is loaded from the CDN ("should not be used in production" console warning); local e2e `DashboardE2ETest::testCategoryFilter` fails locally but passes in CI.
- Releases (`v*` tags trigger the Docker publish workflow) still need the user's confirmation.
- Measured on 16.6k articles (Loupe 1.1): reindex of an up-to-date index ~10 s / 23 MB (119 MB peak when a document changed); build from an empty index 437 s / 253 MB peak; index 720 MB (format, not fragmentation).
- Local `make test-integration` is flaky ("Premature end of PHP process" in GoldenPathTest, passes on rerun); cause not proven, suspected memory (710 leftover sources in `app_test`). CI is the gate.
- The production image is never built in CI (only by the publish workflow on a `v*` tag). Locally it only builds from a clean export (`git archive HEAD | tar -x`), because the working copy holds a dangling `.playwright-mcp` symlink that is not in `.dockerignore`. Add a production build and smoke test to CI in step 4.
- Gotchas: the entrypoint is copied into the image, so entrypoint changes need `docker compose build php`; a hook blocks shell commands that combine `git push` with the word "main" (push the branch and create the PR in separate commands); `rm -rf` is blocked (use `gio trash`, which does not work under `/tmp`); the Caddyfile is a single-file bind mount, so after editing it recreate the container (`docker compose up -d --force-recreate --no-deps php`), a restart is not enough; the Playwright `browser_*` tools reject the self-signed certificate (use a context with `ignoreHTTPSErrors`); never put the local hostname or user name into issues, PRs or comments.
- A registered temporary git worktree remains at the session scratchpad (`.../scratchpad/ci-repro`); `git worktree prune` removes the entry once the directory is gone.

---

## Resume Prompt

Copy and paste this to resume:

---

You are the lead on the News Aggregator project. Read `.claude/handoff/SESSION-CHECKPOINT.md` — that is your state. Continue with the first open item under "What Was Decided". Do not read anything else unless the checkpoint tells you to.
