# Progress

Current state of the project. This file, together with [DECISIONS.md](DECISIONS.md) and [SPEC.md](SPEC.md), is enough to resume the work after an interruption.

## Done
- Specification approved for section 0 (questions, structure, packages, and hard parts), 4 December 2026. Decisions are recorded in [DECISIONS.md](DECISIONS.md).
- Public repository `2Hasan/harbot` created with the first commit: `docs/SPEC.md`, `LICENSE` (MIT), `.gitignore`, and `README.md`.
- `.gitattributes` added for LF line endings.

- Laravel 13.45 with the locked packages (Filament 5.12.4, Nutgram 2, Horizon 5.52, spatie/laravel-backup), on PHP 8.5 (D-002, D-003, D-024).
- Docker stack with PHP 8.5, PostgreSQL 19, and Redis, running with `docker compose` (D-034). Extensions checked in the container.
- Admin panel at `PANEL_PATH`, with built-in TOTP and recovery codes (D-015, D-017). Owner account from `.env` via `admin:create` (D-025).
- Horizon at `{PANEL_PATH}/horizon`, behind the admin login (D-026).
- Audit log (append-only, secrets masked) and settings storage (encrypted secrets) (D-028, D-029).
- Design tokens, self-hosted fonts, and the Filament theme. Light and dark modes are checked (D-030).
- Bot mark generator (D-031). Arabic strings in `lang/ar`.
- Style page at `/{PANEL_PATH}/style`, reviewed in light and dark mode.
- Pint, Larastan level 9, and Pest pass locally: 19 tests (D-032).
- CI workflow for GitHub Actions (D-033).

## In progress
- **Phase 1 is complete except for your approval of the style page.** Stop here until you approve it (§12 and §15).

## Next
- After approval, phase 2: bots (add by token, lifecycle, webhook route, deduplication, ordered processing, `/ping`, `bot:sync`, `bot:poll`).
- Before phase 2: spike that Nutgram 5 uses Guzzle, for the outgoing capture hook (D-016).

## Known issues
- The PHP-version blocker is resolved (D-024, option A). The openspout override is documented there and has a planned revisit point.
- Docker Desktop needs virtualization enabled in BIOS on this machine. It was enabled, and the engine now runs. If the engine stops after a restart, check firmware virtualization first (D-034).
- The local `.env` holds a test owner password (`ADMIN_PASSWORD`) for local checks only. Replace it with your own before any real use, and set your real `ADMIN_EMAIL`.
- Page loads take about 8 to 10 seconds in development on the Windows bind mount. Not a correctness issue. To investigate in a later phase.
- Opening a page in the browser pane can show an old copy from the browser cache. Use a cache-busting query string when checking changes.
- The Sail shell script does not run on Git Bash (D-034).
- Filament 5 requires openspout 4.23 (D-024). The override is in place and documented.
- The Sail-generated `compose.yaml` was checked. Its PostgreSQL image is set to `postgres:19-alpine` (D-004).
- To verify: Filament 5.12.4 against the GitHub advisory for CVE-2026-48505 (D-017).
- To verify in phase 2: Nutgram 5 uses Guzzle, so the outgoing capture hook applies (D-016).
- To verify in phase 3: Nutgram 2 allows the methods needed to enforce the registrar (D-009).
- The specification still mentions resetting OPcache from the web process. The effective step is `horizon:terminate` (D-007).
