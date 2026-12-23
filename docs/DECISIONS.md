# Decisions

Every significant technical decision, with a short reason. Newest decisions are appended at the bottom. Each entry keeps its number so other documents can refer to it.

## D-001 Name, license, visibility
- Name: **Harbot**. Repository: `2Hasan/harbot`, public.
- License: MIT, copyright holder "Harbot contributors".
- Reason: the owner wants the project open source. The license is the common permissive default.

## D-002 PHP 8.5
- Reason: 8.5 is the newest PHP that Laravel 13 officially supports (Laravel's table lists 8.3 to 8.5). PHP 8.6 was released on 19 November 2026, but Laravel 13's table does not list it yet. Move to 8.6 when Laravel adds it.

## D-003 Laravel 13 and the core packages
- Locked in `composer.lock`: `laravel/framework` v13.45.0, `filament/filament` v5.12.4, `nutgram/laravel` 2.0.0 (with `nutgram/nutgram` 5.0.3), `laravel/horizon` v5.52.0, `spatie/laravel-backup` 10.5.0, `composer/semver` 3.6.0, `dragonmantank/cron-expression` v3.6.0, `openspout/openspout` 4.23.0.1 (see D-024).
- Dev: `pestphp/pest` v5.3.0, `pestphp/pest-plugin-laravel` v5.0.0, `phpunit/phpunit` 13.3.6 (Pest 5 requires phpunit 13), `larastan/larastan` v3.15.0, `laravel/pint` v1.32.0, `laravel/sail` v1.71.0.
- Reason: the newest stable versions that Composer resolves together for PHP 8.5. Exact versions are always the ones in `composer.lock`.
- `composer audit` is clean with Filament 5.12.4. Filament 5.12.0 had 13 advisories, all fixed by 5.12.1 or later.

## D-004 PostgreSQL 19
- Reason: DDL statements run inside a transaction in PostgreSQL, so a failed plugin migration rolls back cleanly (§4). JSON columns suit settings and payloads. A GIN index on normalized text serves full-text search (§9). If PostgreSQL 19 is not yet available as an official image when Sail is set up, use PostgreSQL 18 and record that here.

## D-005 Plugin trust model
- Plugins run inside the application process with its full privileges.
- Reason: the owner is the only uploader and trusts every plugin. The rule "plugins do not query system tables" is a documented convention (`docs/plugins.md`). The table-prefix rule is enforced in code (D-011).

## D-006 Plugin verification in a separate process
- `plugin:verify` runs through Symfony Process with the same PHP binary.
- Reason: a syntax error or a class redeclaration must not crash a panel request. A fresh process loads the new version of a class that is already loaded elsewhere.

## D-007 Restarting workers after plugin changes
- After any install, update, or uninstall, run `horizon:terminate`.
- Reason: PHP never unloads classes. A reset of OPcache in the web process only clears FPM's cache. Workers keep the old code until they restart.

## D-008 Per-chat ordering
- Each chat has a Redis sorted set keyed by `update_id`, and a per-chat lock held by one worker at a time.
- The worker re-checks for new items after releasing the lock, so no update is lost in the gap.
- Reason: Telegram does not guarantee order when it retries. Different chats still run in parallel.

## D-009 Plugin registrar
- Plugins receive `PluginNutgram`, a subclass of `Nutgram`, instead of the raw instance.
- It enforces that commands belong to the plugin's declared list and that callback data starts with the plugin slug.
- Reason: §4 requires enforcement, and a raw instance would let a plugin bypass it. Whether Nutgram 2 allows these methods to be overridden is checked at the start of phase 3.

## D-010 Reserved names
- Reserved slugs: `src` (tracking prefix, §9). Reserved commands: `start`, `help`.
- Reason: a plugin named `src` would produce start payloads that clash with the tracking prefix `src_`.

## D-011 Table prefix enforcement
- Plugin migrations go through `PluginMigrator`, which compares the table list before and after each run. An unprefixed table rolls the plugin's migrations back and marks it `broken`.
- Reason: §4 requires the check. Wrapping the migration in a transaction (D-004) makes the rollback clean.

## D-012 Free-text routing
- Active conversations first. Then plugins with free text enabled, in the priority set per bot. `FreeTextHandler::handle(): bool` returns `true` to stop the chain.
- An exception counts as handled, so one message is never answered twice.
- Reason: the spec asks for a stopping rule. Treating an exception as handled avoids a second reply from a lower-priority plugin.

## D-013 Active conversations
- A plugin starts a conversation only through `PluginContext`, which records its owner.
- One active conversation per user per bot. Starting a new one replaces the old one.
- Reason: free-text routing needs to know which plugin owns the conversation.

## D-014 Bot mark
- Generated from `telegram_id`, not from `username`.
- Reason: a username can change in BotFather. The telegram id never changes, so the mark stays stable.

## D-015 Panel path and Horizon
- The panel path comes from `.env`. Horizon sits under the same prefix, as `/{panel}/horizon`.
- Reason: the spec makes the panel path configurable, and Horizon should move with it.

## D-016 Outgoing message capture
- A middleware on the Guzzle handler stack records every `send*` and `edit*` call, with the source taken from a context stack and tokens redacted.
- Simulation mode (§9) uses the same interception point and returns fake responses.
- Reason: one choke point covers plugins, broadcasts, scheduled tasks, the panel, and the simulator. Whether Nutgram 5 uses Guzzle is checked in the first spike of phase 2.

## D-017 Admin two-factor authentication
- Filament 5's built-in TOTP and recovery codes, not an external package.
- Filament 5.12.4 is used. It is above 5.6.5, which fixes the recovery-code race condition in GHSA/CVE-2026-48505 (affected 5.0.0 to 5.6.4). The fix is confirmed against the GitHub advisory during phase 1.
- Reason: fewer dependencies, and the framework maintains it.

## D-018 Scheduled plugin tasks
- The Laravel scheduler runs a dispatcher every minute. It evaluates each task's cron expression with `dragonmantank/cron-expression` in the bot's time zone, and takes a lock per (bot, plugin, task).
- Reason: tasks are configured per bot and per time zone, which the system scheduler alone does not support.

## D-019 Exports
- `openspout/openspout` 4.23.0.1 for CSV and XLSX. It is the 4.x API that Filament also uses, which is why it is 4.x and not 5.x (see D-024).
- Reason: a lighter dependency than `maatwebsite/excel`, which needs PhpSpreadsheet for the same output. CSV files are UTF-8 with a BOM so Excel shows Arabic correctly.

## D-020 Fonts and design tokens
- Noto Kufi Arabic for titles and Noto Sans Arabic for body text, both self-hosted under the OFL license. A monospace face is used only for code-like values.
- Design tokens are defined once as CSS variables and used through the Filament theme.
- Reason: §12 sets this direction. The fonts are free, open, and cover Arabic.

## D-021 Language of code and interface
- Code identifiers and comments in English. Interface text only in `lang/ar`.
- Reason: the owner's decision in §0. Keeps the code readable for contributors of an open-source project.

## D-022 Line endings
- `.gitattributes` sets `* text=auto eol=lf`.
- Reason: on Windows, git otherwise warns about converting line endings on every commit.

## D-023 Local development
- All application runtime runs in Laravel Sail on Docker. Local PHP is used only for Composer operations.
- Reason: §2 requires Sail. It also keeps the extensions the app needs (such as `pdo_pgsql`) inside the container, not in the host PHP install.
- Host-only exception: Composer on Windows ignores `ext-intl`, `ext-pcntl`, and `ext-posix`. These are Linux or container extensions and exist in the Sail image.

## D-024 Filament 5 and openspout (decided: option A)
- Status: **decided by the owner: option A.** The reason given: a small library may change in the future, so it is safer to stay on the latest PHP than on older packages.
- Every Filament 5 release tested (5.9 to 5.12.4) requires `filament/actions` → `openspout/openspout ^4.23`. openspout 4.23 declares `php ~8.1 || ~8.2 || ~8.3` only, so Composer cannot install it on PHP 8.4 or 8.5. Nutgram 2, Pest 5, and spatie/laravel-backup 10 require PHP 8.4 or newer, so no single PHP version satisfies all of them as published.
- Option A: keep PHP 8.5 and the latest packages. Add a custom Composer repository that relaxes openspout 4.23's PHP constraint. Reversible once Filament drops openspout 4.
- Option B: use PHP 8.3, the minimum in §2. Pin the last releases of Nutgram, Pest, and spatie/laravel-backup that support PHP 8.3.
- Implementation: `composer.json` has one `repositories` entry, of type `package`. It defines `openspout/openspout` 4.23.0.1 from the upstream v4.23.0 tag (commit `28f6a0e`). The source and autoload are unchanged. Only the PHP constraint is relaxed, to `>=8.1`. The root requires `openspout/openspout ^4.23`, so Composer resolves the override over the Packagist 4.23.0.
- Risk: openspout 4.23 does not list PHP 8.4 or 8.5, so its authors have not tested it there. The export tests in phase 9 cover CSV and XLSX output on PHP 8.5.
- Revisit: when `filament/actions` stops requiring `openspout ^4`, remove the repository entry and the openspout pin, and use the upstream openspout 5.x.
- Audit: `composer audit` is clean with this override in place.

## D-025 Owner account
- One owner, created with `php artisan admin:create` from `ADMIN_NAME`, `ADMIN_EMAIL`, and `ADMIN_PASSWORD` in `.env`. The command refuses to run when a user already exists, and it requires a password of at least 12 characters.
- `User` implements `FilamentUser`, and `canAccessPanel()` returns true. Without it, Filament limits the panel to the local environment.
- Reason: §1 and §11 ask for a single admin account created from `.env`, with no registration and no reset routes.

## D-026 Horizon behind the admin login
- Horizon lives at `{PANEL_PATH}/horizon`. `Horizon::auth()` requires a signed-in user in every environment.
- Reason: Horizon's default lets everyone in the `local` environment in. §6 requires the same login as the panel.

## D-027 Login rate limiting
- Filament's login page already limits failed attempts (`rateLimit(5)`), and its MFA challenge has its own limiter. No extra code is added.
- Reason: §11 asks for a rate limit on login, and the built-in one covers it. Checked in `vendor/filament/filament/src/Auth/Pages/Login.php`.

## D-028 Audit log
- `audit_logs` is append-only: `AuditLog` throws on update and delete.
- Keys that look like secrets (`password`, `token`, `secret`, `recovery`, `private_key`, `api_key`, `apikey`) are masked before saving. The list is narrow on purpose, so an ordinary key such as `key` is never hidden.
- Login, failed login, and logout are recorded from the start (§8).
- Reason: §8 asks for an audit log from phase 1, and entries must never contain secrets.

## D-029 Settings storage
- `settings` holds key and JSON value pairs. Secret values are encrypted with `Crypt`, and each `set()` call writes an audit entry with the secret masked.
- Reason: §10 requires encrypted secret settings and an audit trail for changes.

## D-030 Design system in code
- Tokens are CSS variables in `resources/css/filament/admin/theme.css`, with light and dark values. The Filament theme is registered with `viteTheme()`, and the primary color is the saffron accent `#A8761F`.
- Fonts are `@fontsource` packages (OFL), installed through npm and bundled by Vite. Nothing is downloaded by hand.
- Reason: §12 asks for one token set, self-hosted fonts, and a custom theme instead of Filament's default look.

## D-031 Bot mark
- Generated from SHA-256 of `telegram_id`: a 5×5 grid, mirrored left to right, with one saffron accent cell.
- Reason: the mark stays the same for the same bot, even when its username changes (D-014).

## D-032 Quality gates
- Pint in check mode, Larastan at level 9 with no baseline, and Pest. Feature tests use the PostgreSQL `testing` database with `RefreshDatabase`.
- Reason: §2 and §13 require all three to pass on every push.

## D-033 Continuous integration
- GitHub Actions on push and pull request. Service containers: PostgreSQL 19 and Redis. PHP 8.5 and Node 24. Steps: Composer, npm build, Pint, Larastan, Pest.
- The service credentials exist only in the workflow file. They are not repository secrets.

## D-034 Local runtime on Windows
- The Sail shell script (`./vendor/bin/sail`) refuses Git Bash (MINGW64), and Sail supports Windows only through WSL 2. The stack therefore runs with `docker compose` directly, from the Sail-generated `compose.yaml`.
- Reason: Docker Desktop must have virtualization enabled in BIOS, or its engine cannot start.

## D-035 Nutgram 5 uses Guzzle (spike result for D-016)
- Checked in `vendor/nutgram/nutgram/src/Nutgram.php`: every Telegram call goes through a `GuzzleHttp\Client`, and `Configuration::clientOptions` passes Guzzle options through. The outgoing capture hook (D-016) can therefore attach a handler-stack middleware. It is built in phase 6, with message capture.
- Reason: the spike was required before phase 2. The answer is yes, so D-016 stands.

## D-036 Bot lifecycle and statuses
- `status` is `active` or `paused` (`BotStatus`). Deleting is a soft delete, and `Bot::isActive()` requires the bot not to be trashed. New bots start paused. Nothing is sent to Telegram until the bot is activated.
- Activation sets the commands first, then the webhook, and only then the status. A failure never leaves a webhook pointing at a bot still marked paused.
- Deleting removes the webhook on a best-effort basis. If Telegram refuses, the bot is still soft-deleted and the panel says so. A deleted bot ignores updates anyway.
- Reason: §3 leaves the failure cases open. This order keeps the stored state and Telegram's state consistent in the common failure.

## D-037 Webhook intake and duplicate updates
- `POST /telegram/{uuid}` opts out of CSRF, because Telegram cannot send a token. The secret header is compared with `hash_equals`. The controller answers 200 after queueing the update.
- Duplicates are filtered with `Cache::add('telegram:seen:{bot}:{update_id}')` for 48 hours. `Cache::add` is atomic on the Redis cache store, so two copies cannot both pass.
- Reason: §3 asks for an atomic check. The cache is simpler than a table and needs no cleanup job.

## D-038 Update pipeline as Nutgram middleware
- The pipeline stages are listed in `BotRuntime::PIPELINE`, and each is registered as Nutgram middleware. Stage 1 drops edited messages. The built-in handlers run after the pipeline.
- Caveat: Nutgram's `middleware()` prepends each entry (`array_unshift`). When more stages are added, check the order in a test, or register them in reverse.
- Reason: §3 requires one ordered pipeline. Nutgram's middleware is the existing mechanism.

## D-039 Ordered processing of a chat's updates
- This implements D-008. Each (bot, chat) has a Redis sorted set of raw update JSON, scored by `update_id`, and a Cache lock with a 150-second lease.
- The job takes the lock, drains the set in order, and releases the lock. It then re-dispatches itself if updates arrived meanwhile. A failing update is reported with the token removed and dropped, so it cannot block its chat.
- The job timeout is 55 seconds, below Horizon's 60-second worker timeout, and the lease is longer than the timeout. The `updates` queue is first in Horizon's default supervisor.
- A paused or deleted bot's waiting updates are discarded.
- Reason: §3 requires ordering per chat and parallelism across chats.

## D-040 Keeping the token out of errors and logs
- Guzzle's exception messages contain the request URL, and the URL contains the token. `TelegramApi` never rethrows the original exception. It throws `TelegramApiException` with a message from `lang/ar/telegram.php`.
- The job reports failures through `Redact::report`, which replaces the token with `••••`. The profile photo download logs only the bot id.
- Reason: §11 forbids logging tokens.

## D-041 Pest plugin for PHPStan
- `pestphp/pest-plugin-phpstan` is a dev dependency. Without it, Larastan at level 9 cannot see Pest's test methods (`get`, `actingAs`, `artisan`), and the phase 1 test files fail the analysis.
- Reason: D-032 requires Larastan to pass on the test folder too. The plugin is Pest's own, so no suppression is needed.

## D-042 Telegram calls in tests are answered offline
- `Tests\Support\FakeTelegram` installs a Guzzle mock handler through `telegram.client_options.handler`. The real Nutgram client runs on top of it, so request shapes are tested as they are sent. No test reaches Telegram.
- Reason: tests must not depend on the network or on a real bot token.

## D-043 Plugin registrar (resolves D-009)
- Plugins register on `PluginNutgram`, a subclass of Nutgram. While a plugin registers, it may add only the commands it declares in `commands()`, and callback data that starts with its slug and a colon. Every other listener (catch-all callbacks, text, message types, fallbacks, middleware, updates) is refused.
- All-or-nothing: the handler registry is copied before a plugin starts, and restored if its `register()` throws. A command already owned by another plugin on the same bot is refused.
- Caveat: outside registration, the instance is an ordinary Nutgram. A plugin that keeps the instance can still reach it, so the trust model of D-005 still applies.
- Reason: §4 asks for enforcement at registration time. Nutgram's listeners are public and not final, so a subclass can check them. Nutgram keeps handlers in one protected array, so a rollback is a single copy.

## D-044 Plugin handler runs
- Every plugin handler runs through `PluginCall`: it gets a new `PluginContext` for that run, and its failures are contained. A failure is logged with the token removed, and a private chat gets a short Arabic notice. An exception counts as handled (D-012).
- If a callback handler leaves the query unanswered, the system answers it with a notice (§3). The `answerCallbackQuery` call is tracked to know this.
- Reason: §4 requires that a failing plugin cannot crash the worker or affect the others. The alert and stats parts of §4 come with phases 7 and 9.

## D-045 Free text, /start payloads, and conversations
- Free text goes to the plugins the owner opted in for the bot (`bot_plugin.free_text`), in priority order, then slug. The first plugin that returns true stops the chain. Plugins must implement `HasFreeText`.
- `/start {slug}_{payload}` goes to that plugin's `onStart()` if it is enabled and implements `HasStartPayload`. `src_` payloads are a plain welcome until start-link tracking arrives in phase 10.
- A conversation is a Nutgram conversation step, stored with the plugin's slug as its owner (D-013). The step is wrapped in a static closure, so it serializes without the plugin object.
- Reason: §4 defines the routing order. Nutgram already runs an active conversation before any other handler, which gives the "active conversation first" rule of D-012.

## D-046 Nutgram details that shaped phase 3
- Nutgram matches `/echo` only when nothing follows it. Commands with arguments need a second pattern, `echo {arguments}`. The registrar registers both, and checks declarations against the bare name.
- Nutgram resolves typed handler parameters through its container, which does not know the `PluginNutgram` class. Built-in handlers therefore take no parameters and capture the bot instead.
- `setMyCommands` sends the command list as a JSON string in the request body. Telegram accepts it, and the tests read it that way.
- Reason: found by running the tests against the real client, not by reading the docs.

## D-047 Where plugins live, and the /ping removal
- Installed plugins are folders in `storage/plugins/{slug}` (`PLUGINS_PATH`). The registry caches the valid manifests, registers a PSR-4 autoloader per namespace at boot, and writes the `plugins` table on `sync()`. Per-bot assignments are in `bot_plugin`.
- The temporary `/ping` is removed. The example plugin (`examples/plugins/example`) provides `/ping`, along with `/echo`, `/ask`, `/button`, free text, and a `/start` payload. Tests copy the example or the fixtures into a temporary folder with `usePlugins()`.
- `plugin:make` creates a skeleton, and `plugin:build` packages a folder into a ZIP with its files at the root. Full upload validation, installation, and migrations come in phase 4.

## D-048 Upload validation and staging
- The checks run in this order: the file is really a ZIP (finfo), the archive limits (entries, uncompressed bytes, compression ratio), path safety, symbolic links, operating-system clutter skipped, the extension whitelist (php, json, md), a single top folder or the root for plugin.json, the manifest rules, and the duplicate rules.
- `requires` is a semver constraint, checked against `config/platform.php` with `composer/semver`. A new slug is needed to install. An update needs a higher version. No command may already belong to another plugin.
- The archive is extracted to `plugins/.staging/{uuid}`, which is removed again if any check fails.
- Reason: §4 lists these checks, and the archive checks run before any file is written.

## D-049 Verification in a separate process
- `plugin:verify` runs through Laravel's Process, in a fresh PHP process. It loads the candidate folder, checks that the class implements BotPlugin, and compares `commands()` with plugin.json.
- Autoloaders are keyed by folder and prepended. In testing, an update verified against the installed copy's autoloader, so the candidate's own folder must win.
- Reason: §4 requires a separate process, so a syntax error or a class clash cannot take down the panel request.

## D-050 Migrations: tracking and the prefix rule
- A plugin's migrations are tracked in `plugin_migrations`, apart from the system's migrations. One run is one transaction (D-004). The prefix check runs inside that transaction, so a stray table is rolled back with the rest.
- On a fresh install, an unprefixed table marks the plugin broken and keeps its folder, so it can be inspected and removed (D-011). On an update, the previous version is restored instead.
- Table names are read unqualified, because PostgreSQL otherwise returns them as `public.name`, which breaks the prefix check.
- `PluginTable` adds the prefix `plugin_{slug}_` to every table name.
- Reason: §4 and D-011. The transaction makes the rollback clean on PostgreSQL.

## D-051 Install, update, and removal
- Install: the folder moves into place, the row is written, the migrations run, the `installed()` hook fires, and the audit log records it. A failed install removes the folder, and restores the previous status of a removed plugin.
- Update: the old folder moves to `plugins/.backups` until the new one migrates. A failure restores the old folder. After success, `updated()` fires, enabled bots get their commands synced, and the backup is deleted.
- Removal: the plugin is disabled on every bot, and `uninstalling()` fires. Without the data option, tables and migration records stay, and the status becomes removed. With it, the migrations are rolled back, the assignments and the row are deleted, and the bots are synced.
- Lifecycle hooks that throw are logged and do not undo the operation. Workers restart through `horizon:terminate`, unless `PLUGINS_RESTART_WORKERS` is false (D-007).
- Reason: §4 spells out each path. Hook errors are logged because a plugin's own bug should not block the owner's installs.

## D-052 Panel upload
- The Plugins page uploads a package. It installs the plugin, or updates it when the slug is already installed. The removal action asks whether to drop the data.
- The plugin page with its settings and the per-bot toggles arrive in phase 5.
- Reason: §4 describes the upload, and the same installer serves the panel and the `plugin:*` commands.

## D-053 Per-bot assignments and their rules
- Every bot has a row in `bot_plugin` for every installed plugin. A new bot gets the rows at creation, and a default-enabled plugin starts on only when its required settings can already be filled. A newly installed plugin gets rows on the existing bots, off. The owner is asked, in a notification, whether to enable it on all current bots.
- Enabling is refused while a required setting is empty, and when the bot would pass 100 commands (the two built-in commands included). Each enable, disable, or settings change sets the bot's command menu again (`syncCommands`). Enabling calls `enabledFor()`, and disabling calls `disabledFor()`. A hook that throws is logged.
- Reason: §4 names these rules, and Telegram itself refuses more than 100 commands for a bot.

## D-054 Plugin settings and secrets
- A plugin's settings are stored per bot, as JSON in `bot_plugin.settings`. A secret value is encrypted with `Crypt`, and its key is listed under `__secret_keys`. An empty secret in the form keeps the stored value, and secrets are never shown in a form.
- `PluginContext::setting()` reads the bot's value, and decrypts a secret. A value that cannot be decrypted (for example after an APP_KEY change) reads as null and is logged.
- Reason: §4 requires secrets to be encrypted and masked.

## D-055 Panel: the bot page and the plugin page
- The bot page lists its installed plugins, with the toggle, the settings form (built from `settings()`), and the free-text switch and priority. The plugin page shows the README (as Markdown) and the bots the plugin runs on, with a toggle per bot.
- Both tables read the assignment through the model, so the booleans come back as real booleans. PostgreSQL returns pivot booleans in a form that does not cast.
- Reason: §4 describes both pages. The tests render the tables and toggle a plugin from the bot page.

## D-056 Free-text routing rules in the panel
- Only a plugin that implements `HasFreeText` can be given free text. The priority is clamped to 0 to 999, and lower numbers are offered free text first. Ties are broken by slug.
- Reason: §4 sets the order of the chain, and the panel is where the owner sets it.
- Reason: §15 puts the example and the registry in phase 3, and the upload path in phase 4. Keeping the example in the repository gives a working reference without any install step.

## D-057 Recording incoming updates (phase 6)
- The first pipeline stage, `RecordUpdate`, records every update before anything else decides what to do with it: the user (`telegram_users`), their status with this bot (`bot_user`), the chat (`chats`), and the message (`messages`). Messages, captions, commands, callback presses, and edits are stored. Media keeps its kind and `file_id`, and nothing is downloaded.
- An edit updates the stored message, sets `is_edited` and `edited_at`, and is never dispatched. A repeated copy of a stored message changes nothing except the last-seen time.
- The schema follows §10. Telegram ids are signed 64-bit integers. `bot_user.source_link_id` is left for §9, when the source links table exists.
- The recorder is fail-open. If a write fails, the failure is logged without the token, and the update still reaches the handlers.
- Reason: §5 requires every interaction to be recorded, and the stage order keeps a banned user's message in the history.

## D-058 Capturing outgoing messages (D-016 built)
- `CaptureOutgoing` is a Guzzle middleware on the bot's client. It records every successful `send*` and `edit*` call, using the Telegram result. The text comes from the request when the result does not carry it.
- The source comes from `OutgoingSource`, a stack. A plugin handler runs under `plugin`, and a panel reply under `panel`. Anything else is `system`. `broadcast` and `task` exist in the enum, and phases 8 and 10 set them.
- A client built for a bot records what it sends. The client that adds a token has no bot, so it records nothing. Only messages are captured, not `getMe`, `setWebhook`, or `setMyCommands`.
- The token is never stored. A failure to record is logged without the token, and the send still returns its result.
- Reason: D-016 chose one choke point so that plugins, broadcasts, tasks, and the panel are all recorded without any of them logging anything.

## D-059 Pipeline order and the Nutgram prepend
- `BotRuntime::PIPELINE` lists the stages in the order they run: `RecordUpdate`, `SkipBannedUsers`, `SkipEditedMessages`. The runtime registers them in that order, and Nutgram runs global middleware in registration order, so the first stage runs first.
- This corrects D-038's caveat. The first version registered the list in reverse, on the assumption that `middleware()` prepends. Then `SkipEditedMessages` ran before `RecordUpdate`, and edits and banned users' messages were dropped before they were stored. The HistoryTest cases for edits and bans check this order.
- Reason: the order of recording and skipping decides what the history keeps.

## D-060 Blocked and banned statuses
- `blocked_bot` is set in two cases: a `my_chat_member` update with status `kicked` or `left` in a private chat, or a 403 on a send whose description is "bot was blocked by the user".
- It returns to `active` on a `member` update in a private chat, or on any message from the user in a private chat.
- `banned` is set and lifted only by the operator. A block or an unblock never changes a ban. A ban applies to this bot only.
- A banned user's updates are recorded, but nothing is dispatched to the built-in handlers or to plugins, and nothing is sent back.
- Reason: §5 defines the three statuses and says who sets each one.

## D-061 Arabic search normalization
- `ArabicText` normalizes text before it is stored in `search_text` and before a search. It removes tashkeel and the tatweel, folds the alef forms into bare alef, folds ta marbuta into heh and alef maqsura into ya, maps Arabic-Indic and Persian digits to ASCII, and lowercases Latin text.
- Search uses a GIN index on `to_tsvector('simple', coalesce(search_text, ''))`. Each word of the term is matched as a prefix, and every word must match. A term with no word in it finds nothing.
- Reason: Postgres has no Arabic stemming configuration. The simple configuration keeps each word whole, and the normalization makes spellings with and without marks match.

## D-062 Retention
- Messages are kept for 90 days by default. The setting `messages.retention_days` is stored in `AppSettings`, and the panel accepts 1 to 3650 days.
- `messages:prune` runs once a day, scheduled in `routes/console.php`. It deletes messages older than the setting, in batches. Users, chats, and tags are kept.
- The scheduler has to run: `php artisan schedule:run` every minute from cron in production, or `php artisan schedule:work` in development.
- Reason: §5 says the retention is configurable and pruned daily by the scheduler.

## D-063 Panel: the users tab and the user page
- The bot page has a users tab, read-only, with status, tags, message count, and last seen. Tag names come from one subquery, so the table costs one query and not one per row. Filters are by status and by tag. Search covers names and usernames, with LIKE characters escaped.
- The user page is at `bots/{bot}/users/{user}`. It shows who the user is, their tags, and the conversation: their messages and the messages sent to them in any chat, newest page first and oldest at the top. Media shows as a placeholder with its kind, edits are marked, and group messages name their group.
- Actions on the page: reply (sent with the source `panel`), ban and unban (with confirmation), and tags (per bot, created from the same select). Every ban, unban, and tag change is audited.
- A refused reply because the user blocked the bot is shown as that case. Any other failure gets a generic notice, since Telegram's own text can contain the token.
- Reason: §5 and §12 name the users tab, the user page, the chat view, and the reply from the panel.

## D-064 Relations and eager loading
- `BotUser` has no `tags()` relation. Its pivot is filtered by the owning bot, so eager loading would evaluate that filter against the wrong bot. Tags are read by `UserModeration::tagsOf()`, and the table reads them by subquery.
- Reason: a relation that is correct only when lazy-loaded is a trap for the next change.

## D-065 Flood control (phase 7)
- Each bot has a limit (default 20 messages a minute, range 1 to 1000) and a cooldown (default 60 seconds, range 1 to 3600). Both are set per bot from the bot page.
- Counting uses Laravel's `RateLimiter` on Redis. The counter and the cooldown are separate keys, so a cooldown never extends itself while it lasts. When the limit is passed, the counter is cleared, so counting starts again after the cooldown.
- The stage is `ControlFlood`. It runs after the edit skip, so edits never count. The owner is exempt. A user who is ignored is still recorded, and the stored message is marked `is_rate_limited`.
- The user is told once, when the cooldown starts. The notice is a reply in a private chat, or an answer to a button press. Groups stay silent. Each time a user hits the limit, `bot_user.rate_limited_count` goes up. A user at or above the repeat threshold (3, in `config/platform.php`) shows in red in the users table, for the owner to decide on a ban.
- Reason: §6 asks for a per-user limit that tells the user once and marks the users who repeat.

## D-066 Maintenance mode (phase 7)
- Each bot has `in_maintenance` and an optional `maintenance_message`. An empty message uses the default in `lang/ar/operations.php`.
- The stage is `MaintenanceMode`, the last one. A user's message or button press is answered with the message and nothing reaches the handlers or the plugins. A button press is answered, so it stops spinning.
- Judgment: §6 says "every message". I apply that to private chats only. In a group the bot stays silent, because a reply in every group chat would be spam. Recording is unchanged, and membership changes still pass through, so a block is still noticed during maintenance.
- The owner keeps using the bot. The bot list and the bot page show the state.
- Not yet: scheduled tasks and broadcasts that wait during maintenance. They come in phases 8 and 10.

## D-067 Alerts (phase 7)
- Settings are in `AppSettings`: the owner's Telegram id, the alerts bot, and a switch for each kind of alert. The page is "التنبيهات" in the panel. A test alert ignores the switches, so the channel can be checked.
- Six kinds exist now: a plugin failure, a webhook error or growing queue, a failed job, a long wait on a queue, a backup failure, and a plugin installed, updated, or removed. The health check, broadcast, and scheduled-task alerts come with their phases.
- Alerts go from the alerts bot to the owner. The owner has to send `/start` to the alerts bot first, or Telegram refuses the first message.
- Alerts of one kind are grouped: at most one a window of 600 seconds per key, and it reports how many happened since the last one. The window and the count are kept in the cache.
- If the alerts bot is paused, not configured, or Telegram refuses, the alert is written to the log with the reason. The panel overview that shows them is phase 11. Error text is passed through the token redactor.
- Links in an alert are absolute, built from `APP_URL`.

## D-068 Webhook monitor (phase 7)
- `bot:check-webhooks` runs every five minutes for each active bot, through `BotManager::checkWebhook`. Telegram's own status is the source.
- An alert goes out for a new error (its timestamp is newer than the stored one), and for a queue of waiting updates that is at least 100 and larger than at the last check. Both are grouped per bot. An unreachable Telegram is not treated as a webhook failure.

## D-069 Backups (phase 7)
- `spatie/laravel-backup` is configured in `config/backup.php`. Only `storage/plugins` is included, without `builds`, `.staging`, and `.backups`. The database is dumped with `pgsql`. Retention keeps every backup for seven days, then one a week for four weeks, with no monthly or yearly copies.
- Destinations: the local disk. A copy also goes to `backup-s3` when `BACKUP_S3_BUCKET` is set. That needs `league/flysystem-aws-s3-v3`, which is not installed. It is documented in the README, not added as a dependency.
- The package's own mail notifications are off, so the owner gets Harbot's alerts only.
- The schedule is `backup:run` at 02:30 and `backup:clean` at 03:00. The panel page lists the backups in the folder, newest first. It downloads one only when its path is in that list. "Back up now" queues `backup:run`.
- The README holds the restore procedure and the warning that `APP_KEY` is required to decrypt tokens and plugin secrets, and must be kept outside the server.

## D-070 Horizon queues (phase 7)
- Four supervisors, one per queue, so a large job never delays a reply. `updates`: one attempt, timeout 60 seconds, highest priority. `default`: three attempts with backoff, timeout 120. `broadcasts`: three attempts, timeout 300, one worker. `exports`: two attempts, timeout 600, one worker.
- `REDIS_QUEUE_RETRY_AFTER` is 660, longer than the longest timeout, so a running job is never handed to a second worker. The default was 90.
- Long-wait alerts: Horizon's `LongWaitDetected` event. The thresholds are per queue in `horizon.waits`.
- The dashboard is linked from the panel navigation, in a group named "العمليات", and it opens in a new tab. It stays behind the admin login (D-026).

## D-071 Per-bot operations (phase 7)
- The `bots` table gains `flood_limit`, `flood_cooldown`, `in_maintenance`, and `maintenance_message`.
- Changes go through `BotOperations`, which audits them as `bot.maintenance_started`, `bot.maintenance_ended`, and `bot.limits_changed`. Values outside the ranges are refused.

## D-072 Pipeline order (phase 7)
- The stages run in this order: `RecordUpdate`, `SkipBannedUsers`, `SkipEditedMessages`, `ControlFlood`, `MaintenanceMode`. Recording comes first, so a banned, ignored, or maintenance user's message is still kept. The ban check comes before flood control, so a banned user does not use up the limit.

## D-073 PostgreSQL client version
- The first `backup:run` failed here with "pg_dump: error: aborting because of server version mismatch" (server 19.0, client 18.7). pg_dump refuses a server newer than itself.
- The Sail image installs `postgresql-client-$POSTGRES_VERSION`, and the default is 18. `compose.yaml` now sets that build argument to 19, so the vendored Dockerfile stays untouched. Rebuild the app image with `docker compose build laravel.test` after pulling this change. The build needs `WWWUSER` and `WWWGROUP` set (both 1000 in `.env.example`). Without them the image build fails at `groupadd`.
- Reason: the server is PostgreSQL 19 (D-004), and a backup that cannot run is worse than no backup.

## D-074 Recipients are frozen when sending starts (phase 8)
- Starting a broadcast copies the audience into `broadcast_recipients` in one `INSERT ... SELECT`, with status `pending`. The audience is the active users with a private chat with the bot, narrowed by the filters. A later change to users or tags does not reach a running broadcast.
- Tags match on any: a user with at least one included tag is in, and a user with an excluded tag is out.
- The count shown before sending is the same query, run at that moment.

## D-075 Each recipient is sent to at most once (phase 8)
- One job per recipient on the `broadcasts` queue. Before it calls Telegram, it moves the recipient from `pending` to `sending` in one guarded update. A second run finds it not pending and does nothing.
- A refusal from Telegram is final. 403 marks the recipient `blocked` and the user `blocked_bot`. Any other refusal marks it `failed` with Telegram's reason.
- 429 is not a refusal to deliver. The job waits `retry_after` and tries again, up to three times. That is safe, because Telegram did not deliver the message.
- A worker that stops mid-send leaves its recipient `sending`. After 15 minutes the scheduler closes it as failed with an unknown outcome. It is never sent again, since the message may already have reached the user.

## D-076 Throttling (phase 8)
- 20 messages a second per bot (`platform.broadcasts.per_second`). The spec says about 25. 20 keeps room for replies to users. A Redis rate limiter counts every worker together, and a job waits in 50 ms steps for a free slot.
- Broadcasts go only to private chats, so the group limits of Telegram do not apply here.

## D-077 The photo is uploaded once (phase 8)
- The first send of a photo uploads the file. Its `file_id` is stored on the broadcast, and every later recipient is sent that `file_id`. A Redis lock (60 seconds, waiting up to 30) makes sure only one worker does the first upload.
- A test send uploads the photo each time and stores nothing.

## D-078 Scheduling and the bot's state (phase 8)
- The time is typed in the bot's time zone, converted to UTC and stored. `broadcasts:dispatch-due` runs every minute, with `withoutOverlapping`.
- A due broadcast waits while its bot is paused, deleted, or in maintenance. It starts on the first run after the bot is ready.
- A running broadcast holds its sends while its bot is paused or in maintenance. The job waits two minutes and looks again. If the bot is deleted, the broadcast is cancelled.
- Judgement call: the spec says only that a scheduled broadcast waits during maintenance. Maintenance is meant to stop the bot for users, so a running broadcast waits too.

## D-079 Lifecycle and the composer (phase 8)
- Every change is one guarded update: draft or scheduled to sending, sending to paused and back, and any open state to cancelled. A refused change raises a message that the panel shows as it is.
- The composer creates its draft inside Filament's transaction. The job that copies recipients is queued `afterCommit`, so it never reads a broadcast the database has not saved yet.
- A broadcast completes when no recipient is pending or sending. The owner gets one alert with the final counts, through the new alert kind `broadcast`. A cancelled broadcast gets the same alert once its last message in flight has finished.
- The owner's test message is recorded with source `panel`, not `broadcast`, because it is the operator's check and not part of the audience.

## D-080 Telegram HTML in broadcasts (phase 8)
- Accepted tags: b, strong, i, em, u, ins, s, strike, del, tg-spoiler, blockquote, pre, span with class `tg-spoiler`, code with a `language-*` class, and a with an http, https, or tg link. Any other tag or attribute is refused, and so is an unclosed or out-of-order tag.
- A bare <, >, or & in the text is refused, since Telegram needs them escaped. Length is counted in UTF-16 units, as Telegram counts it: 4096 characters for text, 1024 for a photo's caption.
- The preview rebuilds only the allowed tags, with escaped attribute values, so the preview page never shows markup outside that set.
- Buttons: up to eight, one per row, text up to 64 characters, and http or https links only.

## D-081 Update log and the per-update trace (phase 9)
- Every update the job reads is logged once, after it runs: bot, Telegram chat and user ids, plugin, command, result, note, duration, and any error. The error message and the stack trace are redacted and the trace is capped at 8000 characters.
- While an update runs, the parts that decide its result are written to `UpdateTrace`, which is reset for each update. The pipeline records a skip with its reason (banned, edited, flood, maintenance). `PluginCall` records a handled update or a failure with the plugin's name. The built-in replies record `system`.
- A command or button counts as handled once its handler has run, whatever the handler returns. Free text counts as handled only when the plugin returns `true`, because the router passes free text on to the next plugin otherwise.
- The command is stored without the bot mention and the arguments: `/PING@harbot extra` is `/ping`. Anything that is not a command is `(text)`, `(button)`, or `(event)`.
- Logs are kept 30 days (`platform.update_log.retention_days`). `Prunable` removes them, and `model:prune` runs daily.

## D-082 Daily rollups (phase 9)
- `stats:rollup` runs each morning at 00:10 and rebuilds the last three completed days. Each day is rebuilt in one transaction, so running it again changes nothing.
- Command figures count updates a plugin or a built-in handler took (handled or failed): executions, errors, and the average and 95th-percentile duration, per bot, plugin, and command. Bot figures count incoming and outgoing messages, the users who wrote that day, and new users.
- The charts read the rollups for completed days, and count today from the live data, so they are never a day behind. The rollups are kept indefinitely, because each day is small.
- Judgement call: days are counted in `platform.stats.time_zone`, which is Asia/Bahrain, and not in UTC, because the operator works in that zone. The setting can change it.

## D-083 System health (phase 9)
- The checks are: Horizon (at least one running master), the scheduler (a heartbeat within three minutes, written every minute by a scheduled closure, and failing when it has never run), Redis, the database, disk space (warning below 15% free, failing below 5%), failed jobs (warning when any), the last successful backup (warning when none has succeeded, warning after 26 hours, failing after 48), and each active bot's webhook (failing on a Telegram error in the last day, warning above 100 waiting updates).
- The backup time is recorded by Spatie's `BackupWasSuccessful` event, so the check needs no file scan.
- `health:check` runs every five minutes. The results are cached for the panel. Each failing check raises one grouped alert of the new kind `health`, so repeated failures do not flood the owner.

## D-084 Audit coverage (phase 9)
- Changes to two-factor sign-in are audited from the user model: enabling it (`user.two_factor_enabled`), disabling it (`user.two_factor_disabled`), and regenerating the recovery codes (`user.recovery_codes_regenerated`). The secret and the codes are never written, and the entry holds no details.
- The other actions named in §8 were already recorded by the phases that own them. Exports are recorded in phase 10.

## D-085 Insight pages (phase 9)
- The update log and the audit log are read-only resources in the "السجلات" group. The update log filters by bot, plugin, result, and date. The audit log filters by action, target type, and date. Neither page can create, edit, or delete.
- Charts sit at the foot of the bot page (messages, active users, executions and errors) and of the plugin page (executions and errors across bots), with a 7, 30, or 90 day period. They live in `App\Filament\Charts`, outside the discovery path, so the dashboard does not pick them up by itself.
- The system health page shows every check with its state and when it last ran, a button to run the checks now, and a link to Horizon.

## D-086 Start-link tracking (phase 10)
- A tracking link's payload is `src_` followed by eight random lowercase letters and digits. It is checked against Telegram's rules for start payloads: at most 64 characters, from A-Z, a-z, 0-9, "_" and "-".
- A user's first link is kept as their source. A later link never replaces it. A link the bot does not have is ignored, and the welcome goes out as usual.
- Per link: the users it brought in, and how many were still active after 7 and 30 days. "Still active after N days" means their last visit is at least N days after their first.

## D-087 Scheduled plugin tasks (phase 10)
- `plugins:run-tasks` runs every minute and queues each task whose cron expression is due, in the bot's time zone. The job checks the bot and the plugin again when it runs.
- Two runs of one task for one bot never overlap: a Redis lock is held for up to 15 minutes. Each run is recorded in `plugin_task_runs`, which is pruned after 30 days.
- A failed run is logged without the token, and raises a grouped alert of the existing kind `plugin_failure`. A new alert kind was not added, because the owner already gets these alerts for plugins.
- "Run now" on the plugin page queues the task for every active bot the plugin is enabled on.

## D-088 Bot simulator (phase 10)
- A turn runs through the bot's real pipeline and plugins. The Telegram calls go to a local transport that answers as Telegram would. Nothing reaches Telegram.
- A simulated turn is marked on the client, and the recording stage and flood control skip it. So no user, conversation, message, statistic, or update log entry is written. The update log is written by the job, which the simulator never runs.
- The transcript lives in the page's state, so it is lost on reload. Plugins check `isSimulation()` before any call to an outside service.

## D-089 Data exports (phase 10)
- Users (with tags, source, status, and dates) and conversations (within dates, and optionally for one Telegram user) are exported to CSV or Excel. Each request is recorded and audited, and the file is written on the `exports` queue.
- CSV files start with a UTF-8 byte order mark, so Excel shows Arabic correctly. A text cell that starts with `=`, `+`, `-`, or `@` gets an apostrophe in front, so it cannot run as a formula.
- A file is kept for 24 hours and deleted by `exports:prune`, hourly, together with its record. The download requires a signed-in session, and an expired export returns 404.
- Dates are read in the bot's time zone, so a day means the operator's day.

## D-090 Global search and quick actions (phase 10)
- Ctrl+K or ⌘K opens the search. Bots and plugins are searched as Filament searches resources. Users (by name, username, or Telegram id), the text of messages (with the Arabic normalization of the conversation search), and quick actions are added as their own categories.
- A user or a message opens the bot user's page with the bot that saw them most recently.
- The quick actions are: create a bot, upload a plugin, a new broadcast, a new export, and the system health page. They match by their name.

## D-091 Tags from plugins (phase 10)
- `PluginContext::addTag()` and `removeTag()` change the tags of the user talking to the bot. A tag that does not exist is created with the neutral color `gray`. A user the bot has never seen cannot be tagged, and the call returns `false`.
- The panel's own tagging (phase 6) is unchanged. The plugin guide is in `docs/plugins.md`.

## D-092 Overview (phase 11)
- The overview is the panel's home page. It lists what needs attention first: failed updates and failed plugin tasks in the last 24 hours, failing system checks (which include each bot's webhook), bots in maintenance, and broadcasts being sent. A single sentence says when nothing needs attention.
- The activity section shows the updates and the failed ones of the last 24 hours, the five most used commands, and a chart of messages received and active users per day across all bots. The active-user line adds up each bot's count, so a user active on two bots counts twice.
- Nothing on the overview is stored. It reads the update log, the plugin task runs, the cached health checks, and the statistics.

## D-093 Users page (phase 11)
- The Users page lists the users of every bot, one row per bot and user, the same as the bot's own Users tab. A person who uses two bots has two rows, each with that bot's status, tags, source, and counts. The bot is a column.
- Filters: bot, status, tag, and tracking link. A tag belongs to one bot, so the tag filter matches the tag and the bot of the row. Two bots can each have a tag called "vip" without mixing. The search finds a name or username in any bot.
- An export is for one bot, because each bot has its own users and time zone. It reuses the users export (D-089) with the date range in that bot's time zone.
- `BotUser::bot()` includes deleted bots. A deleted bot keeps its users and their history, so the name still shows. Force-deleting a bot removes its users, tags, and links through the database cascade.
- The query parts that the bot's tab and this page share (the tag names of a user, the tag filter, and the search across names and usernames) live in `App\Conversations\UserListing`.

## D-094 Settings page (phase 11)
- Settings is one page with cards: the account, two-factor sign-in, the general settings, and a summary of alerts and message retention. Alerts and retention keep their own pages and forms, linked from Settings, so their tests and forms stay as they were.
- The owner's Telegram id moved from the alerts page to Settings, since the spec lists it there. The stored key is unchanged (`operator.telegram_id`). The alerts page still shows it and uses it for test sends.
- The account changes the name and the email. The email must be unique. The audit entry records the names of the fields that changed, not their values.
- The password change asks for the current password, then a new one of at least 12 characters (the same minimum as `admin:create`), then a confirmation. It signs out every other session (`Auth::logoutOtherDevices`) and keeps this one signed in.
- Two-factor sign-in is set up, turned off, and given new recovery codes on the profile page. The panel now has that page (`->profile(isSimple: false)`), and Settings shows the state with a link to it. The screens are Filament's own. They were not rebuilt here.
- The default time zone is stored as `general.default_time_zone` through `AppSettings`, so changes are audited. New bots start in it. The configured zone (`telegram.default_time_zone`) is the fallback when nothing is stored or the stored value is not a valid zone. Existing bots keep their zone.
- The reply to an unknown command is stored as `general.unknown_command_reply`, at most 500 characters. An empty value restores the built-in text. It is still sent only in private chats, and groups stay silent (§3).

## D-095 Standards pass against §12 to §14 (phase 11)
- Lazy loading is an error outside production: `AppServiceProvider::boot` calls `Model::preventLazyLoading(! isProduction())`. A missing eager load fails in local development and in tests, instead of showing up later as a slow page. The full suite passes with the guard on (§13, D-064).
- The root address `/` redirects to the panel. The stock Laravel welcome view was removed, since it is not part of the design (§12).
- In the interface, "إضافة" means a plugin only (§12). Adding a bot is "ربط بوت" in the labels, the audit log, and the insight actions. The broadcast button adder is "زر جديد". Filament's create labels say "إنشاء", through overrides in `lang/vendor/filament-actions/ar/create.php` and `lang/vendor/filament-panels/ar/resources/pages/create-record.php`. The bot list button, the bot create page title, and its submit button say "ربط بوت" (`bots.add`). The create-another button says "ربط بوت وبدء ربط آخر" (`bots.add_another`).
- A view added under `resources/views/filament` needs `npm run build` before its classes apply. Tailwind only compiles classes it has seen when the build ran. Until then the search mark rendered at its full size.

## D-096 Polling for local development (phase 11)
- `bot:poll` runs `App\Telegram\ResilientPolling` in place of Nutgram's polling loop, which has three faults. On a restart it handles only the newest pending update and drops the rest. It moves the offset by the number of updates, not to the next update id, so an update can be handled twice after a gap in the ids. It ends on the first network timeout or flood-control refusal.
- The new loop asks with the offset set to the last update id plus one, so each update is handled once, in order. The first call after a start takes the whole backlog Telegram still holds. A network error waits 3 seconds and asks again. A 429 waits Telegram's `retry_after` (5 seconds if it gives none) and asks again. Either way the offset does not move, so the same updates come back.
- Any other Telegram error still stops the command, so a revoked token (401) or a second poller with the same token (409) is reported instead of retried.
- An error in one handler is reported, and the next update still runs.
- Checked with the fake transport in `tests/Feature/Telegram/ResilientPollingTest.php`. Checked against live Telegram on 6 December 2026: after the restart, `/start` got its reply and the log showed no error.

## D-097 English added, and the default language (phase 11)
- The interface has two languages: `lang/en` is the default and `lang/ar` stays. `APP_LOCALE=ar` switches to Arabic. `.env.example` and the fallback now say `en`. The local `.env` is set to `en` too.
- The two languages have the same 616 strings, with the same `:placeholders`. `tests/Unit/Translations/LanguageParityTest.php` fails if they drift apart.
- The test suite runs in Arabic: `phpunit.xml` sets `APP_LOCALE=ar`, so the existing assertions on Arabic text still hold. English is checked in the browser, not in the suite.
- The text a user can see, which was hard-coded in PHP, is now translated: the simulator's button label (`simulator.button`), the list separator (`app.list_separator`), and the bot mark's alt text (`app.bot_mark_label`). Dates follow the app locale in the statistics and on the system health page, instead of a fixed `ar`. The simulator's test user is named "Tester".
- Left in Arabic on purpose: the style page's sample text, which shows the Arabic font; the sample text that `plugin:make` writes into a new plugin; and the Arabic docblocks.
- At first the language was set only in the environment. D-098 adds the switch in Settings. The bot's replies follow the same setting, so the bot answers in the same language as the panel.
- Checked in the browser on 6 December 2026: the login page, the bot create page (its title and both submit buttons), and the overview. The layout is LTR with `lang="en"`.

## D-098 Install page and the interface language (phase 11)
- First run: until an owner account exists, every page leads to `/install` (`App\Http\Middleware\RedirectUntilInstalled`). The guard runs in the web group and in the panel's own middleware. The health check (`/up`) and Telegram's webhook stay open. The webhook is authenticated by its secret header.
- The installer asks for the interface language, the default time zone for new bots, and the owner account (name, email, and a password of at least 12 characters). It is open only until the owner exists. After that, `/install` leads to the panel.
- The owner is created by `App\Users\CreateOwner`, which the installer and `admin:create` share, so both follow the same rules (§11). The owner, the language, and the time zone are saved in one transaction, under a cache lock. Two installs at once cannot both create an owner.
- The interface language is stored as `general.locale` (`en` or `ar`), set at install and changed in Settings. It is applied per process: `ApplyInterfaceLocale` for web requests and the panel, `BotRuntime::makeWith` for each bot client (webhook, poller, and simulator), and a `Queue::before` hook for jobs. A running `bot:poll` process takes a changed language when it restarts.
- Until the owner stores a choice, the language is `APP_LOCALE` (`en` in `.env.example`).
- Checked by tests: the guard and its open paths, the install itself, the refusal of a second install, the form checks, the language saved from Settings, and the locale applied on the next request. The installer was not run in the browser, because the local database already has an owner and a reset would remove the demo data. The Settings form was not checked in the browser either: its header button did not open the modal in the browser pane.

## D-099 No owner credentials in .env (phase 11)
- `admin:create` asks for the owner's name, email, and password in the terminal. The password is hidden as it is typed, and the command asks for it twice. Before this change the command read `ADMIN_NAME`, `ADMIN_EMAIL`, and `ADMIN_PASSWORD` from `.env`, which kept a plain-text password on disk.
- The install page at `/install` covers first-time setup in the browser, so `.env` no longer needs owner values. `ADMIN_*` is removed from `.env.example`, the README, and `config/admin.php`. This supersedes the owner-from-`.env` rule in D-024 and in the first phase.
- The owner rules are the same in both paths: one owner, a password of at least 12 characters, and the same hashing.

## D-100 Full review of the code and the design (after phase 11)
- **One update can no longer block a chat.** An update leaves the chat's queue before it runs, and a batch stops taking updates after 40 seconds. When the timeout stops a worker, `ProcessChatUpdates::failed()` frees the lock and queues the rest. Before, an update that hung was run again each time and held up its chat for good (D-008).
- **The webhook route is outside the web group.** With database sessions, each Telegram update added a session row. When an update cannot be queued, its id is forgotten, so the copy Telegram sends again is accepted.
- **A broadcast always ends.** Resuming goes through `PrepareBroadcast`, which copies the recipients once under a row lock, so a pause right after the start no longer leaves the broadcast stuck. A send that waits a whole day is closed as failed.
- **Exports** run for at most 590 seconds, below the worker's 600 and the queue's 660, and a stopped export is marked failed. Negative group ids stay numbers.
- **Backups succeed when they succeed.** The backup package looks up its own notifications after each run, and the config listed none, so every good backup ended as a failure with an alert. All six are listed now, with no channel.
- **Plugins under PHP-FPM.** The verifier uses `php_binary()`. `PHP_BINARY` is the FPM server there, and every upload would have failed. After an install or an update, the plugin's files are dropped from OPcache, because the README turns timestamps off. `builds` is a reserved slug, and the registry skips that folder; it had logged a warning on every start.
- **Buttons inside notifications raise an event.** Filament sends a notification to the browser as data and drops closures, so "restore" and "enable for all bots" did nothing.
- **Security headers** on every response: no framing by other sites, no type guessing, no referrer to other sites, and HSTS over HTTPS.
- **Navigation (§12, Layout):** the bots come first, each with its mark and state, then Manage, Monitoring, and System. Names are closures, so they follow the owner's language. Message retention opens from Settings, and the style page stays at `/style`, out of the navigation.
- **Color (§12):** `App\Design\Palette` holds every shade. White text on 500 and 600 and dark text on 400 pass WCAG AA. Pages are `paper` and panels are `surface`.
- **A status is a small square and a word** (`hb-status` in the theme), never a colored pill.
- **Arabic:** numbers use western digits, dates read "5 ديسمبر 2026", and `App\Telegram\Username` keeps the "@" in front of a username.
- **Local speed:** file checks on the Windows bind mount took about 1.3 ms each, 400 times slower than inside the container. The local server now runs with OPcache and checks files once a minute, so a page takes about 0.7 seconds instead of 6.5. Set `OPCACHE_REVALIDATE_SECONDS=0` while editing code.
- **Staying up:** the containers come back after Docker restarts, and the optional `bot-poll` service keeps a local bot answering.
- Checked in the browser on 17 December 2026: the panel in dark and light mode, in both languages, and on a phone; and the whole installation on a fresh database, with a refused password first.

## D-101 Second review: plugin settings, security updates, and what keeps a system running (23 December 2026)
- **Plugin settings in two places (§4, §12 Pages 3).** A field has a `scope`. `bot`, the default, is set on each bot's page as before. `plugin` is set once on the plugin page and shared by every bot, which is where the API key of an outside service belongs. The shared values live in a new `plugins.settings` column, with each secret encrypted on its own, as on `bot_plugin`. Uninstalling with "keep data" keeps the row, so the shared settings come back on a reinstall. Deleting the data removes them.
- **More field types:** `textarea`, `select` with `options`, and `url`, added to `text`, `number`, and `bool`. Each field has an optional `help` and `placeholder`. A label, a help text, and an option label are a string or one string per language, so a plugin reads well in both panel languages. Only a `text` field can be secret. A saved secret is never shown again. The form says when one is saved, and an optional secret can be removed with a check box.
- **A plugin can check its settings before they are saved** by implementing `ValidatesSettings`, for example by trying the new key with its service. A refusal keeps the form open with the plugin's reasons and saves nothing. An exception counts as a refusal and is logged with the secret values masked.
- **The declaration is checked at install.** `plugin:verify` refuses an unknown type, a bad or repeated key, a select without options, and a secret that is not text, with the reason. The panel skips a bad field of a plugin installed earlier, instead of failing the bot page.
- `App\Plugins\PluginSettings` now holds all settings logic. `PluginAssignments` keeps the enable rules and asks it what is missing. A missing shared field gives its own message that points to the plugin page. The plugin list and the plugin page show "Needs setup" while a required shared field is empty. A field's default counts as a value.
- The plugin page has its actions: settings for all bots and uninstall. Its details column shows the version, the state, the shared settings, and the commands. A README takes the direction of its own text, and inline code reads left to right without the backticks of the typography styles.
- The example plugin, now 1.1.0, shows both scopes: the reply to `/ping` per bot, and the longest text `/echo` repeats for every bot.
- **The plugin list is cached as plain arrays** (pull request #1, merged on 18 December 2026). Laravel 13.49 applies `cache.serializable_classes => false` to every store, so cached `PluginManifest` objects came back as `__PHP_Incomplete_Class`, and every request failed to boot once a plugin was installed. The same break turned up again in this review, after the security update, before that pull request was merged here. Its fix, which checks the shape of each cached entry and reads the folders again otherwise, is the one kept. Nutgram keeps conversations as strings it serializes itself, so they are not affected.
- **Security updates.** `composer audit` reported advisories for Laravel, Guzzle, Symfony, CommonMark, nette/php-generator, and Pint. All were updated within their constraints (Laravel 13.49.0, Guzzle 8.8.1, Symfony 8.2.2), and Pint's pin moved to 1.32.2. `composer audit` and `npm audit` now report nothing. Filament 5.12.4 has no open advisory, which closes the check left open in D-017.
- **The seeder creates no account.** `db:seed` created `test@example.com` with the password `password`. Every account can open the panel, so a server seeded by mistake would let anyone in.
- **A refused token is reported.** The five-minute webhook check used to ignore an error from Telegram. When Telegram refuses a bot's token, the check now saves the reason as the bot's last error, refreshes it on each check, and alerts the owner once. `Bot::hasRecentError()` is the one rule for "Telegram reported a problem in the last day": the health page and the navigation use it, and the navigation shows such a bot as "Error" in red.
- **Horizon and the scheduler run with the app** in `compose.yaml`, with the same restart policy. Until now nothing ran the queues or the scheduler on a development machine, so broadcasts, exports, alerts, plugin tasks, and the daily backup never happened there.
- Checked in the browser on 23 December 2026: the plugin list, the plugin page with its settings saved, and the bot page with its plugin settings, in English and dark mode on a desktop, and in Arabic and light mode on a phone.
