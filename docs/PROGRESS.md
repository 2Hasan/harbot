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

### Phase 2: Bots (approved and pushed as `10e861a`)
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

### Phase 3: Plugin core (approved and pushed as `f5c57bd`)
- Contracts: `BotPlugin`, `HasFreeText`, `HasStartPayload`, `HasSettings`, `HasScheduledTasks`, `HasLifecycle` (§4). The last three are interfaces only; their panels and runtime come in phases 5, 10 and 4.
- Enforcement at registration: `PluginNutgram` accepts only the plugin's declared commands and callback data with its slug. Other listeners are refused, and a failing plugin is rolled back as a whole (D-043).
- Every handler run gets a fresh `PluginContext`. Failures are logged without the token, and private chats get a short notice. A callback left unanswered is answered by the system (D-044).
- Free text to opted-in plugins in priority order, `/start {slug}_payload` routing, and conversations recorded by owner (D-045).
- Registry: manifests cached, PSR-4 autoloader per plugin at boot, `plugins` and `bot_plugin` tables (D-047).
- The temporary `/ping` is removed. The example plugin in `examples/plugins/example` provides `/ping`, `/echo`, `/ask`, `/button`, free text, and a `/start` payload.
- `plugin:make {slug}` creates a working skeleton, and `plugin:build {slug}` packages it into a ZIP with its files at the root.
- Tests: 87 Pest tests pass, including 30 for this phase. Pint passes on 122 files. Larastan level 9 passes with no errors.

### Phase 4: Plugin upload (approved and pushed as `9ff6c87`)
- Package checks before extraction: a real ZIP, entry, size, and compression-ratio limits, path safety, symbolic links refused, clutter skipped, and the extension whitelist (php, json, md) (§4, D-048).
- Manifest rules now include `requires`, checked with `composer/semver` against `config/platform.php`. A bug where the command loop overwrote the plugin description was found and fixed.
- Duplicate rules: a new slug to install, a higher version to update, and no command already owned by another plugin.
- Verification in a separate process: `plugin:verify` loads the candidate folder and checks its class and its commands() against plugin.json (D-049).
- Migrations tracked per plugin in `plugin_migrations`, run in one transaction, with the prefix check inside it. An unprefixed table marks an install broken, and an update restores the previous version (D-050).
- Install, update, and uninstall with rollback at each step, lifecycle hooks, audit entries, and worker restarts (D-051).
- Commands `plugin:install`, `plugin:update`, and `plugin:uninstall {slug} --drop-data`, plus a Plugins page in the panel that uploads a package (D-052).
- Tests: 119 Pest tests pass, including 20 package tests with malicious and valid archives, and 12 installer tests. Pint passes on 150 files. Larastan level 9 reports no errors.
- Not yet built: the panel's per-plugin page, toggles, and settings (phase 5).

### Phase 5: Per-bot assignment (approved and pushed as `841930c`)
- Every bot has a row for every installed plugin. A new bot gets them at creation, and a default-enabled plugin starts on only when its required settings can be filled. A new plugin is off on existing bots, and the owner is asked in a notification whether to enable it on all of them (§4, D-053).
- Enabling is refused while a required setting is empty, and when the bot would pass 100 commands. Every enable, disable, and settings change sets the bot's command menu again (D-053).
- Plugin settings per bot, with secrets encrypted and never shown in a form. `PluginContext::setting()` reads them (D-054).
- Bot page: the plugin table with the toggle, the settings form, and the free-text switch and priority. Plugin page: the README and the bots table with a toggle per bot (D-055, D-056).
- Tests: 132 Pest tests pass, including 10 for assignments and 3 for the panel tables and pages. Pint passes on 158 files. Larastan level 9 reports no errors.
- Browser check on 5 December 2026: the bot list, its create form, and the empty state render. With demo data (see Known issues), the bot page, its users and tracking-links tabs, and the simulator render. The plugin toggle has not been clicked through, since no plugin is installed.

### Phase 6: Users and conversations (approved and pushed as `1722f7e`)
- Six tables from §10: `telegram_users`, `bot_user`, `chats`, `messages` (with a full-text index on `search_text`), `tags`, and `bot_user_tag` (D-057).
- Every update is recorded in the first pipeline stage: the user, the chat, and the message. Edits are stored on the original message and never dispatched. Media keeps its kind and `file_id` only (D-057).
- Every successful send and edit is captured centrally by a Guzzle middleware, with its source: plugin, panel, or system. The token is never stored (D-058).
- Pipeline order: recording, then the ban check, then the edit check. Nutgram runs global middleware in registration order, and the first version of the runtime got this wrong. Fixed and tested (D-059).
- `blocked_bot` from a block or a 403, `banned` by hand only, and a ban applies to this bot alone (D-060).
- Arabic normalization for search, and a prefix full-text search over every word (D-061).
- Messages are kept 90 days by default, set in the panel. `messages:prune` runs daily from the scheduler (D-062).
- Panel: a users tab on the bot page, and a user page with the conversation, search, reply, ban and unban, and tags. Retention is set on its own page (D-063, D-064).
- Tests: 167 Pest tests pass, including 35 for this phase. Pint passes on 198 files. Larastan level 9 reports no errors.
- Browser check on 5 December 2026, with demo data: the user page shows the conversation, the tags, and the source, and the users list shows all three users. The message text now sets `dir="auto"`, so an English message no longer moves its question mark to the wrong side of an Arabic bubble. Not checked against live Telegram. The scheduler has to run (`schedule:run` each minute, or `schedule:work`).

### Phase 7: Operations (approved and pushed as `acabe95`)
- Flood control per bot: a limit (default 20 a minute) and a cooldown (default 60 seconds), kept on Laravel's Redis rate limiter. An ignored message is recorded and marked. The user is told once, in a private chat. The owner is exempt. Repeat offenders are counted and shown in the users table (D-065).
- Maintenance mode per bot: a message in private chats, a quiet group, membership changes still recorded (D-066).
- Alerts through the alerts bot to the owner: six kinds, each on or off. Repeats are grouped in 10-minute windows with their count. A failed delivery goes to the log. A test alert ignores the switches (D-067).
- Webhook monitor every five minutes: alerts for a new error and for a growing queue above 100 (D-068).
- Backups: database and `storage/plugins` daily, seven days then four weeks kept. The panel lists, downloads, and starts a backup. The README has the restore procedure and the `APP_KEY` warning (D-069).
- Horizon: one supervisor per queue, retry window 660 seconds, long-wait alerts, and a navigation link (D-070).
- Per-bot settings through audited actions (D-071). Pipeline order: recording, ban, edit skip, flood, maintenance (D-072).
- Postgres client raised to 19 in `compose.yaml`, because `pg_dump` 18 refuses a 19 server (D-073).
- Tests: 203 Pest tests pass, including 36 for this phase. Pint passes on 222 files. Larastan level 9 reports no errors.
- Browser check on 5 December 2026: the message retention, alerts, and backups pages render. The backups page returned HTTP 500 until its folder was made readable by the app user (see Known issues). Not checked against live Telegram. Health check, broadcast, and scheduled-task alerts come with phases 8 to 10. The overview that shows fallback alerts is phase 11.
- The image needs `WWWUSER` and `WWWGROUP` set. Both are 1000 in `.env.example`.

### Phase 8: Broadcasts (approved and pushed as `c6d2c56`)
- Composer: text in Telegram HTML (checked before sending: allowed tags, escaped `<`, `>`, `&`, link schemes, length in UTF-16 units), an optional photo, up to eight URL buttons, and a live preview (D-080).
- Audience: active users with a private chat with the bot, filtered by last seen, language, and included or excluded tags. The count is shown before sending (D-074).
- Recipients are copied when sending starts, so a running broadcast does not change with the audience (D-074).
- Send now, or schedule in the bot's time zone. A test goes to the owner's chat first (D-078, D-079).
- Delivery on the `broadcasts` queue, one job per recipient. Each recipient is sent to at most once. 403 marks the user as blocked, other refusals mark the recipient as failed, and 429 is waited out (D-075).
- Throttled to 20 messages a second per bot, shared by all workers (D-076). The photo is uploaded once and reused by file_id (D-077).
- Pause, resume, and cancel. Progress refreshes every three seconds. The owner gets one alert with the final counts, through the new alert kind `broadcast` (D-079).
- A worker that stops mid-send leaves its recipient in `sending`. After 15 minutes the scheduler closes it as failed, since its outcome is unknown (D-075).
- Tests: 245 Pest tests pass, including 42 for this phase. Pint passes on 251 files. Larastan level 9 reports no errors.
- Browser check on 5 December 2026: the broadcast list, its empty state, and the composer render. Sending and scheduling were not clicked through, since they reach Telegram, and the broadcast page needs data. Not checked against live Telegram. The scheduler has to run every minute for scheduled broadcasts to start.

### Phase 9: Insight (approved and pushed as `f5d11d9`)
- Update log: every update the bot processes is logged once, with its bot, chat and user, plugin, command, result (handled, unhandled, failed, or skipped with a reason), duration, and any error with its stack trace. The error and trace never contain the token. Logs are kept 30 days and pruned by `model:prune` (D-081).
- Statistics: `stats:rollup` each morning rebuilds the last three completed days into `command_stats_daily` and `bot_stats_daily`, in the statistics time zone. Charts count today from the live data (D-082).
- Charts at the foot of the bot page (messages, active users, executions and errors) and the plugin page (executions and errors across bots), with 7, 30, and 90 day periods (D-085).
- Audit log: read-only, filterable by action, target type, and date. Changes to two-factor sign-in are now audited too, without the secret (D-084).
- System health: Horizon, the scheduler heartbeat, Redis, the database, disk space, failed jobs, the last backup, and each active bot's webhook. `health:check` runs every five minutes and raises one grouped alert for each failing check (D-083).
- Tests: 265 Pest tests pass, including 20 for this phase. Pint passes on 283 files. Larastan level 9 reports no errors.
- Browser check on 5 December 2026: the audit log, the update log, system health, and the Horizon dashboard render. The audit log has rows; the update log is empty. Not checked against live Telegram. The scheduler has to run every minute for the heartbeat, the statistics, and the health checks to work.

### Phase 10: Growth and tools (approved on 8 December 2026, pushed)
- Simulator on each bot's page: try commands, buttons, and free text through the bot's real pipeline and plugins, with the replies shown as a chat. Nothing reaches Telegram, and nothing is recorded: no user, conversation, message, statistic, or update log entry. A failed turn shows its error and stack trace (D-088).
- Start links: tracking links `https://t.me/{bot}?start=src_…`, managed on the bot page. Each link shows the users it brought in and how many were still active after 7 and 30 days. A user's first link is kept as their source (D-086).
- Scheduled plugin tasks: a plugin declares cron tasks in `tasks()`. `plugins:run-tasks` queues each due task every minute, in the bot's time zone, and a lock stops two runs of one task overlapping. Runs are recorded and pruned after 30 days. A failed run raises a grouped `plugin_failure` alert. "Run now" is on the plugin page (D-087).
- Exports: users and conversations to CSV (with a byte order mark, so Excel shows Arabic) or XLSX. Text cells that start with `=`, `+`, `-`, or `@` are escaped. Files are kept 24 hours, pruned hourly, and downloadable only by a signed-in user (D-089).
- Global search (Ctrl+K or ⌘K): bots and plugins as Filament searches them, plus users by name, username, or Telegram id, message text with the Arabic normalization, and quick actions (D-090).
- Plugins can tag the user they are talking to with `PluginContext::addTag()` and `removeTag()` (D-091). The plugin developer guide is in `docs/plugins.md`.
- Tests: 297 Pest tests pass (775 assertions), up from 265 at the end of phase 9. The phase 10 tests are in `tests/Feature/Growth` and the fixture plugin in `tests/Fixtures/plugins/tboom`. Pint passes on 318 files. Larastan level 9 reports no errors.
- Browser check on 5 December 2026: the plugin list and the exports list render. The plugin detail page and the export files need data. Not checked against live Telegram. Scheduled tasks, scheduled broadcasts, and exports need the scheduler and the queue workers to run.
- Phase 10 sets the `task` source, which the enum already has. The source links column (§9) is built with the start links.

### Phase 11: Polish (approved on 8 December 2026)
- The overview is the home page: what needs attention first, then the last 24 hours, the most used commands, and a chart of messages and active users across all bots (D-092). It replaces the empty default dashboard.
- Empty lists for broadcasts and start links offer their create action in place of the empty message.
- Corner radii follow §12 on the system health, backups, simulator, and user pages: 6px for panels, 3px for buttons and inputs. Chat bubbles keep their softer radius.
- Motion is already turned off by `prefers-reduced-motion` in the theme. Each overview status is a square with a word beside it, and each link has a visible focus ring.
- The README covers local setup on Windows with `docker compose`, the bot test options, the test and analysis commands, the plugin guide, and the production notes.
- The global Users page (§12, Pages 5, D-093): every bot's users in one list, with filters for bot, status, tag, and tracking link, a search by name or username, and an export of one bot's users. A row opens the user's page, with its chat, tags, and bans.
- The Settings page (§12, Pages 10, D-094): the account (name, email, password), the two-factor state with a link to the profile page where it is set up, the owner's Telegram id, the default time zone for new bots, and the reply to an unknown command. Alerts and message retention keep their own pages, linked from Settings.
- Tests: 319 Pest tests pass (861 assertions). They include 5 for the overview in `tests/Feature/Overview`, 7 for the Users page in `tests/Feature/Users`, and 10 for the Settings page in `tests/Feature/Settings`. Pint passes on 333 files. Larastan level 9 reports no errors.
- Browser check against §12 (5 December 2026, on localhost, signed in with a test account): the Settings page in light, dark, and phone width; the Users page's empty state and phone width; the profile page; and the two-factor setup dialog, opened and cancelled with nothing saved. The check found two faults, both fixed: the Settings values sat on the wrong side of their labels (`dir="ltr"` on the `<dd>`, now `<bdi>`), and the panel CSS was a stale build, so the new layout classes were missing (rebuilt with `npm run build`).
- Not covered by the browser check: the Users table with rows, and turning two-factor on end to end. Recovery codes are still untested in the browser.
- Standards pass against §12 to §14 (5 December 2026): the global search shows each bot's mark beside its name (`resources/views/filament/search/bot-result.blade.php`). Every file under `app/` and `routes/` declares `strict_types=1`. The README has a single-VPS section: Nginx with HTTPS, upload limits, OPcache, Horizon under Supervisor, the scheduler in cron, and the deploy order. Pint passes on 333 files, Larastan level 9 reports no errors, and Pest passes 320 tests (862 assertions).
- Second pass against §12 and §13 (6 December 2026): lazy loading is an error outside production, and the suite passes with it on (D-095). `/` redirects to the panel, and the stock Laravel welcome view is removed. In the copy, "إضافة" means a plugin only: the bot labels read "ربط بوت", and the broadcast button adder reads "زر جديد". The search mark's classes were missing from the built theme until `npm run build`; now it shows at 20px in light and dark mode and on a phone. Browser check: 17 panel pages render with lazy loading on, and the root redirects. Pint passes on 333 files, Larastan level 9 reports no errors, and Pest passes 321 tests (864 assertions).
- Create labels in the panel say "إنشاء" through two translation overrides in `lang/vendor/filament-actions` and `lang/vendor/filament-panels`. The bot list button, the bot create page title, and its submit button say "ربط بوت", and the create-another button says "ربط بوت وبدء ربط آخر". Browser check on the broadcast and bot create pages. Pest still passes 321 tests (864 assertions), Pint passes on 333 files, and Larastan level 9 reports no errors (D-095).
- `bot:poll` no longer stops on a network timeout or a flood-control refusal. It waits and asks again for the same updates, and it handles each update once, in order, including the backlog after a restart (D-096, `app/Telegram/ResilientPolling.php`). Five tests in `tests/Feature/Telegram` cover the offset, the two retries, the stop on other errors, and a failing handler, on the fake transport. Checked against live Telegram on 6 December 2026: after the poller restarted with this code, `/start` got its reply and the log showed no error. The full suite passes 326 tests (881 assertions), Pint passes on 335 files, and Larastan level 9 reports no errors.
- English is added and is the default language (D-097). `lang/en` mirrors `lang/ar` key for key, 616 strings each, and `tests/Unit/Translations/LanguageParityTest.php` checks the keys and the placeholders. The test suite stays in Arabic through `phpunit.xml`. Browser check on 6 December 2026: the login page, the bot create page, and the overview, in English and left to right.
- The install page and the language switch (D-098). Until an owner account exists, every page leads to `/install`, which sets the interface language, the default time zone for new bots, and the owner account. The owner is created by `App\Users\CreateOwner`, which `admin:create` also uses. Settings has an "Interface language" field. A full run had 335 passing tests and one failing test, a guest request to Horizon, which the install guard had redirected. The test now creates the owner first, and it passes (3 of 3). Pint passes on 358 files, and Larastan level 9 reports no errors.
- Validation messages are in Arabic and English: `lang/ar/validation.php` and `lang/en/validation.php`, with the same keys and placeholders. The English file is Laravel's default, with field names. Two tests check the messages in each language. The full suite passes 339 tests (925 assertions), Pint passes on 359 files, and Larastan level 9 reports no errors.
- A full review of the code and the design (D-100, 17 December 2026) fixed reliability bugs in the update queue, the broadcasts, the exports, and plugin uploads; two notification buttons that did nothing; raw keys in the audit log; and the navigation, which now lists the bots first as §12 asks. New tests cover each fix.
- A second review (D-101, 23 December 2026) added plugin settings shared by every bot (an API key is entered once, on the plugin page), more field types, labels in both languages, and a plugin's own check of its settings before they are saved. It also fixed the plugin cache, which broke every request after the Laravel security update; stopped the seeder from creating an account with a known password; reported a token that Telegram refuses; and started Horizon and the scheduler with the app.
- `admin:create` asks for the owner's name, email, and password in the terminal. No owner credentials are kept in `.env` any more, and `config/admin.php` is removed (D-099).

## In progress
- Phase 11 is built, verified, and checked in the browser against §12, except the Users table with rows and two-factor turned on end to end.

## Next
- The Users table with data, and two-factor turned on end to end, if they should be checked by hand.

## Known issues
- On 23 December 2026, Telegram answered 401 Unauthorized for the test bot `h7assandev_bot` (id 1543990509): its token was revoked or replaced in BotFather. The bot shows "Error" in the panel until the new token is entered with "Replace token" on its page. The `bot-poll` service keeps restarting until then, and starts answering once the token works.
- A second account, "Test User" (`test@example.com`, created on 5 December 2026 by the old seeder), is still in the local database. Its password is probably the factory default, so it should be deleted.
- Tests write their deliberate failures to `storage/logs/laravel.log`, marked `testing.ERROR`. They are not errors of the running app.
- Phase 2 was checked against a real Telegram test bot through long polling only (5 December 2026). The bot answered `/start` and `/help`; a plain-text message got no reply. That is what §4 specifies: without a plugin that opts in to free text, the message is recorded and ignored (confirmed on 8 December 2026). The webhook path is not checked: it needs a public HTTPS address, and `bot:sync` would set a localhost webhook. Check it end to end before relying on it.
- `bot:poll` waits and asks again after a network timeout (cURL error 28 on `getUpdates`) or a flood-control refusal (D-096), so the restart loop is no longer needed for those. Other errors still stop it: a revoked token (401) or a second poller with the same token (409). Telegram keeps updates for up to 24 hours, so messages sent while it was down are handled after a restart, in order.
- `getUserProfilePhotos` works. On 8 December 2026, Telegram answered for the live bot with no photos, so the bot mark is shown instead (D-036).
- Profile photos are stored on the `public` disk. Run `php artisan storage:link` once on each machine.- The local database has demo data for browser checks: a bot named "Demo bot" (Telegram id 900100, fake token), three users, two tags, and a tracking link. It was added on 5 December 2026. Deleting it on the Bots page is a soft delete, and its data stays. A force delete removes its users, tags, chats, and messages, since those tables cascade.
- A local database has to run every migration. On the development machine, phases 6 to 11 had not been migrated, and the panel returned HTTP 500 (`relation "update_logs" does not exist`) until `php artisan migrate` ran.
- The panel's front-end CSS has to be built after a view changes (`npm run build`, run inside the app container on Windows, since the host's Rollup binary is missing).
- Run artisan and the tests in the app container as the `sail` user (`docker exec -u sail ...`). `docker exec` runs as root by default, and root-owned files in `storage/` are unreadable by the app: the backups page returned HTTP 500 with "Permission denied" until its folder was given to `sail`.
- The subject of commit `a0fc87c` (phase 10) starts with a UTF-8 byte-order mark. Git accepts it and the history works, so it stays. Removing it would rewrite `main`, which needs a force push, and that is not done.
- Nutgram's `middleware()` prepends each entry. When a second pipeline stage is added, check the order in a test (D-038).
- The PHP-version blocker is resolved (D-024, option A). The openspout override is documented there and has a planned revisit point.
- Docker Desktop needs virtualization enabled in BIOS on this machine. It was enabled, and the engine now runs. If the engine stops after a restart, check firmware virtualization first (D-034). On 8 December 2026 the engine had stopped and the three containers exited. Docker Desktop was started and `docker compose up -d` brought them back. The containers and the `bot-poll` service now come back on their own (D-100).
- Opening a page in the browser pane can show an old copy from the browser cache. Use a cache-busting query string when checking changes.
- The Sail shell script does not run on Git Bash (D-034).
- Filament 5 requires openspout 4.23 (D-024). The override is in place and documented.
- The Sail-generated `compose.yaml` was checked. Its PostgreSQL image is set to `postgres:19-alpine` (D-004).
- To verify: Filament 5.12.4 against the GitHub advisory for CVE-2026-48505 (D-017).
- The outgoing capture hook on the Guzzle handler stack (D-016, D-035) is tested offline in phase 6. On 8 December 2026 it was checked against live Telegram: the bot's replies to `/start` are recorded in the messages table.
- The daily prune runs only when the scheduler runs: `schedule:run` every minute from cron, or `schedule:work` in development (D-062).
- The fixture `contacts_log` replaced `messages` in the migrator test, because `messages` is now a core table. Plugins still cannot create a table without their prefix (D-011).
- The specification still mentions resetting OPcache from the web process. The effective step is `horizon:terminate` (D-007).
