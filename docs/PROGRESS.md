# Progress

Current state of the project. This file, together with [DECISIONS.md](DECISIONS.md) and [SPEC.md](SPEC.md), is enough to resume the work after an interruption.

## Done
- Specification approved for section 0 (questions, structure, packages, and hard parts), 4 December 2026. Decisions are recorded in [DECISIONS.md](DECISIONS.md).
- Public repository `2Hasan/harbot` created with the first commit: `docs/SPEC.md`, `LICENSE` (MIT), `.gitignore`, and `README.md`.
- `.gitattributes` added for LF line endings.

### Phase 1: Foundation
- Laravel 13.45 with the locked packages (Filament 5.12.4, Nutgram 2, Horizon 5.52, spatie/laravel-backup), on PHP 8.5 (D-002, D-003, D-024).
- Docker stack with PHP 8.5, PostgreSQL 19, and Redis, running with `docker compose` (D-034).
- Admin panel at `PANEL_PATH`, with built-in TOTP and recovery codes (D-015, D-017). Owner account from `.env` via `admin:create` (D-025).
- Horizon at `{PANEL_PATH}/horizon`, behind the admin login (D-026).
- Audit log (append-only, secrets masked) and settings storage (encrypted secrets) (D-028, D-029).
- Design tokens, self-hosted fonts, and the Filament theme. Light and dark modes are checked (D-030).
- Bot mark generator (D-031). Arabic strings in `lang/ar`.
- Style page at `/{PANEL_PATH}/style`, reviewed in light and dark mode.
- CI workflow for GitHub Actions (D-033). Not pushed yet, see Known issues.

### Phase 2: Bots (built, waiting for your review)
- Nutgram's Guzzle use is confirmed, so the outgoing capture hook applies in phase 6 (D-035).
- Add a bot from its token alone: `getMe`, duplicate and trash checks, encrypted token and webhook secret, masked token display, profile photo stored best-effort (§3, D-036).
- Lifecycle: activate (commands, then webhook), pause (with drop-pending choice), delete (soft, best-effort webhook removal), restore, permanent delete (username must be typed), refresh info, replace token (same `telegram_id` only), webhook health check (§3, D-036).
- Webhook route `POST /telegram/{uuid}`: 404 for unknown bots, 401 for a wrong secret, 200 and nothing for paused or deleted bots, duplicate filter, then queued (§3, D-037).
- Ordered, parallel-per-chat processing: Redis sorted set per (bot, chat), chat lock, re-check after release, job on the `updates` queue (D-008, D-039).
- Pipeline with its first stage (edited messages are skipped), and the built-in `/start`, `/help`, `/ping`, the private-chat unknown-command reply, silence in groups, and a reply to every callback (§3, D-038).
- `bot:sync` (sets webhook and commands for active bots) and `bot:poll` (long polling for local development) (§15).
- Panel: bots list, add by token, bot page with every lifecycle action, time zone edit (§3).
- Tests: 57 Pest tests pass, offline, through a fake Telegram transport (D-042).
- Quality gates: Pint passes on 88 files, Larastan level 9 passes with the Pest plugin (D-041).

## In progress
- **Phase 2 is complete and waiting for your approval (§15).** Stop here until you approve it.

## Next
- After approval, phase 3: plugin core (contracts, `PluginContext`, command and callback enforcement, free-text routing, `/start` payload routing, registry and runtime loading, example plugin, `plugin:make` and `plugin:build`). The built-in `/ping` is removed in that phase.
- Before phase 3: check that Nutgram 2 allows the methods needed to enforce the registrar (D-009).

## Known issues
- Phase 2 has not been checked against real Telegram. No live bot token was used. Everything runs against a fake transport. Check the webhook end to end with a real bot before relying on it.
- `getUserProfilePhotos` for the bot's own id is assumed to work. If Telegram returns no photo, the bot mark is shown instead (D-036).
- Profile photos are stored on the `public` disk. Run `php artisan storage:link` once on each machine.
- The bot pages in the panel are built but have not been clicked through in the browser yet.
- The CI workflow (`.github/workflows/ci.yml`) is not in git. Pushing it needs the GitHub `workflow` scope: `gh auth refresh -h github.com -s workflow`, then commit and push.
- Nutgram's `middleware()` prepends each entry. When a second pipeline stage is added, check the order in a test (D-038).
- The PHP-version blocker is resolved (D-024, option A). The openspout override is documented there and has a planned revisit point.
- Docker Desktop needs virtualization enabled in BIOS on this machine. It was enabled, and the engine now runs. If the engine stops after a restart, check firmware virtualization first (D-034).
- The local `.env` holds a test owner password (`ADMIN_PASSWORD`) for local checks only. Replace it with your own before any real use, and set your real `ADMIN_EMAIL`.
- Page loads take about 8 to 10 seconds in development on the Windows bind mount. Not a correctness issue. To investigate in a later phase.
- Opening a page in the browser pane can show an old copy from the browser cache. Use a cache-busting query string when checking changes.
- The Sail shell script does not run on Git Bash (D-034).
- Filament 5 requires openspout 4.23 (D-024). The override is in place and documented.
- The Sail-generated `compose.yaml` was checked. Its PostgreSQL image is set to `postgres:19-alpine` (D-004).
- To verify: Filament 5.12.4 against the GitHub advisory for CVE-2026-48505 (D-017).
- To verify in phase 6: the outgoing capture hook on the Guzzle handler stack (D-016, D-035).
- The specification still mentions resetting OPcache from the web process. The effective step is `horizon:terminate` (D-007).
