# Build: Multi-Bot Telegram Platform with Plugins (Laravel)

You are building a production-quality, single-owner system from scratch. This document is the full specification. Save it in the repository as `docs/SPEC.md` and treat it as the source of truth.

## 0. How to Work

- **Before writing any code**, read the whole spec, then reply with:
  1. questions about anything ambiguous or contradictory;
  2. the proposed folder structure;
  3. the package list with versions;
  4. your approach to the hard parts: per-chat ordering of updates (§3), routing of free-text messages and callbacks between plugins (§4), runtime plugin loading in long-running workers (§4), enforcing the plugin table prefix (§4), verifying plugin code in an isolated process (§4), and outgoing message capture (§5).

  Wait for my approval.
- Work in the phases of §15. Stop at the end of each phase, summarize what was done, show test and static-analysis results, and wait for my approval before continuing.
- Keep two files up to date in the repository:
  - `docs/PROGRESS.md`: what is done, what is next, and known issues;
  - `docs/DECISIONS.md`: every significant technical decision, with a short reason.

  If the session is interrupted, these files must be enough to resume.
- Commit after each meaningful step using Conventional Commits (`feat:`, `fix:`, `test:`, `refactor:`, `docs:`).
- If something in this spec turns out to be impossible, unsafe, or a bad idea in practice, say so and propose an alternative instead of working around it silently.
- Do not add features that are not in this spec. Keep the system lean where the spec does not ask for more.

---

## 1. Overview

A private Laravel application that runs **multiple Telegram bots simultaneously** from one codebase. Bot functionality comes from **plugins** uploaded as ZIP files from an admin panel (WordPress-style). Each plugin can be enabled or disabled **per bot**.

- Single user: only me. No registration, no multi-tenancy.
- All UI text is in **Modern Standard Arabic (الفصحى)**, never colloquial. Full **RTL** layout.
- The panel must be fully usable on a phone as well as on a desktop.
- The panel's URL path is configurable from `.env` (not hardcoded to `/admin`).

## 2. Stack

- Latest stable **Laravel**, PHP 8.3+
- **Nutgram** (with its Laravel integration) for the Telegram layer
- **Filament** (latest stable) for the admin panel, with a fully custom theme (§12)
- Noto Kufi Arabic and Noto Sans Arabic, self-hosted (§12)
- MySQL 8 or PostgreSQL (state your choice in `DECISIONS.md`)
- Redis for queues, cache, locks, and rate limiting, with **Laravel Horizon** managing the queues
- **Pest** for tests, **Larastan** (PHPStan) at a high level for static analysis, **Laravel Pint** for code style
- **Laravel Sail** (Docker) for local development
- `composer/semver` for plugin version constraints and `dragonmantank/cron-expression` for plugin task schedules
- GitHub Actions CI that runs Pint (check mode), Larastan, and Pest on every push, with the database and Redis as CI services

Store all timestamps in UTC. Display them in the configured time zone (default `Asia/Bahrain`), using the Gregorian calendar and Western digits (0–9) consistently.

## 3. Bot Management

### Adding a bot
- I enter **only the bot token**.
- The system calls `getMe` and fills in `telegram_id`, `username`, and `name` automatically. An invalid token shows a clear Arabic validation error.
- Store the token with Laravel's `encrypted` cast. Never log it, and never show it in full in the UI (mask it as `123456:••••••abcd`).
- Generate a `uuid` (used in the webhook URL) and a random `secret` (used as Telegram's `secret_token`).
- Fetch and cache the bot's profile photo for display.
- Reject a bot that already exists (unique `telegram_id`). If a soft-deleted bot is added again, offer to restore it with its data.
- Plugins marked `default_enabled` are attached to the new bot automatically.

### Lifecycle
- **Activate**: `setWebhook` (URL `/telegram/{uuid}`, with `secret_token` and an explicit `allowed_updates` list: `message`, `edited_message`, `callback_query`, `my_chat_member`), then `setMyCommands`, status → `active`.
- **Pause**: `deleteWebhook`, status → `paused`. The bot and its data stay in the system. On pause, ask whether to discard pending updates (`drop_pending_updates`).
- **Maintenance**: see §6.
- **Delete**: `deleteWebhook`, then soft delete. The bot's users, messages, and stats are kept and hidden. If the bot is the alerts bot (§6), warn first and clear that setting.
- **Delete permanently**: available for soft-deleted bots only, after typing the bot's username to confirm. Removes the bot and all of its data.
- **Refresh info**: re-runs `getMe` in case the name, username, or photo changed in BotFather.
- **Replace token**: for when a token is revoked in BotFather. The new token must return the same `telegram_id` from `getMe`; then the webhook is set again.
- **Webhook health**: the bot page shows `getWebhookInfo` (pending update count, last error message and date). Bots whose webhook reports errors are flagged in the bot list.
- **Time zone**: each bot has a time zone (default `Asia/Bahrain`), used by scheduled tasks and scheduled broadcasts.

### Webhook handling
- One route for all bots: `POST /telegram/{bot:uuid}`, excluded from CSRF protection.
- Verify the `X-Telegram-Bot-Api-Secret-Token` header with `hash_equals`. Return `401` if it is missing or wrong.
- For an unknown or permanently deleted bot, return `404`. For a paused or soft-deleted bot, return `200` and do nothing, so Telegram does not keep retrying.
- **Deduplication**: ignore an `update_id` already received for that bot (Telegram can resend updates). Use an atomic check (unique key or Redis `SET NX`), not a read-then-write.
- Respond `200` to Telegram **immediately** and process the update in a queued job on the `updates` queue, so slow plugins never cause webhook timeouts or retries. The job receives the raw update JSON and feeds it to a Nutgram instance built for that bot. Do not read `php://input` inside the job.
- **Ordering**: updates from the same chat must be processed one at a time and in the order received, or multi-step conversations break. Different chats must still run in parallel. Propose the mechanism in your plan (§0) and explain its ordering guarantee. A plain `WithoutOverlapping` with release does not guarantee order by itself.
- **Cache isolation**: Nutgram's conversation state and cache must be scoped per bot, so two bots never share state for the same user.
- **Groups**: commands addressed to another bot (`/cmd@otherbot`) are ignored. In groups, the bot never sends the "unknown command", flood, or maintenance replies; it stays silent instead.
- Edited messages are recorded (§5) but not dispatched to plugins.

### Update pipeline
Every update goes through the same ordered pipeline (as middleware), so behavior is consistent and testable:

1. Upsert the Telegram user and chat, and update the per-bot user record (§5).
2. Record the incoming message (§5).
3. Skip it if the user is banned from this bot (recorded, no reply).
4. Apply flood control (§6).
5. Apply maintenance mode (§6).
6. Dispatch it to the plugins enabled for this bot.
7. Write the update log entry (bot, chat, plugin, command, duration, result).

If no plugin handles a command in a private chat, reply with a short, configurable Arabic message.

Every callback query must be answered (`answerCallbackQuery`), or the user's button keeps spinning. If no enabled plugin handles a callback (for example, a button from a plugin that was later disabled), or the handling plugin fails or does not answer, the system answers it with a short Arabic notice.

## 4. Plugin System

### System commands
Two commands belong to the system, not to plugins. Plugins cannot declare them (`start` and `help` are reserved names).

- **`/start`**: replies with a welcome message configured per bot. Its payload is routed as follows:
  - `src_…`: start-link tracking (§9), then the normal welcome;
  - `{slug}_…`: passed to that plugin's `HasStartPayload::onStart()` if the plugin is enabled for the bot; otherwise the normal welcome;
  - anything else: the normal welcome.
- **`/help`**: lists the bot's enabled commands and their descriptions, generated automatically.

### Contract
A plugin is not limited to one command. Real plugins need inline-keyboard callbacks, multi-step conversations, several commands, settings, and scheduled tasks, so the main contract lets a plugin register any handlers it needs. Optional capabilities live in separate interfaces.

```php
namespace App\Plugins\Contracts;

interface BotPlugin
{
    /** Commands shown in Telegram's menu, without the slash: ['sms' => 'إرسال رسالة نصية'] */
    public function commands(): array;

    /** Register handlers: commands, callback queries, conversations, message handlers. */
    public function register(Nutgram $bot, PluginContext $context): void;
}

interface HasSettings
{
    /** Settings fields (key, type, Arabic label, required, secret, default). The panel renders the form. */
    public function settings(): array;
}

interface HasScheduledTasks
{
    /** Recurring tasks: unique name, cron expression, and a handler: fn (PluginContext $context): void */
    public function tasks(): array;
}

interface HasStartPayload
{
    /** Called for /start with a payload that begins with "{slug}_" (the prefix is stripped). */
    public function onStart(string $payload, Nutgram $bot, PluginContext $context): void;
}

interface HasLifecycle
{
    public function installed(): void;               // once, after installation
    public function updated(string $fromVersion): void;  // once, after an update
    public function uninstalling(): void;            // once, before removal
    public function enabledFor(PluginContext $c): void;   // when enabled for a bot
    public function disabledFor(PluginContext $c): void;  // when disabled for a bot
}
```

`PluginContext` is the only way a plugin talks to the system. A new context is created for each update and for each scheduled task run. It gives access to:
- the current bot (id, username, time zone) and the plugin's settings for that bot;
- the current user record, with `tag()`, `untag()`, and `hasTag()` (§9). It is `null` in scheduled tasks and in updates without a user;
- `isSimulation()` (§9). In simulation, every write the context performs (tags, sending outside an update) is a no-op;
- a scoped logger and a scoped cache (keys prefixed with bot and plugin);
- a method to send messages outside of an update (used by scheduled tasks), which goes through the same outgoing capture as everything else.

By convention (stated in the plugin docs), plugins do not query the system's own tables directly.

### Plugin rules
- A plugin may only handle the commands it declares in `commands()`, and its callback data must be prefixed with its slug (e.g. `sms:confirm`). Enforce both, for example by giving plugins a thin registrar around Nutgram instead of unrestricted access, or by validating registrations; explain the choice in your plan.
- **Free-text messages** (not commands, not callbacks): an active conversation started by a plugin always receives the user's next messages. Otherwise, a free-text message goes only to plugins that opt in to free text, in a priority order I set per bot on the bot page; the first plugin that handles it stops the chain. Without an opted-in plugin, free text is recorded and ignored.
- Tables created by plugin migrations must be prefixed with `plugin_{slug}_`. Provide a migration helper that applies the prefix automatically, and verify after migrating (by comparing the table list before and after) that no unprefixed table was created; if one was, roll back and mark the plugin `broken`.
- Plugin migrations are tracked per plugin, so they can be rolled back on uninstall without touching the system's own migrations.
- Plugin settings marked as secret (e.g. API keys) are stored encrypted and masked in the panel.
- A plugin cannot be enabled for a bot until its required settings for that bot are filled in. The panel shows it as "يحتاج إلى إعداد".
- Plugins cannot bring their own Composer dependencies. They may only use packages already installed in the main app. State this clearly in the plugin docs.
- A plugin that throws an exception must not crash the worker or affect other plugins. Catch it, log it with context, count it in stats, trigger an alert (§6), and, in private chats only, reply to the user with a short, polite Arabic error message.

### Package format (ZIP)
```
sms.zip
├── plugin.json
├── README.md            (optional)
└── src/
    ├── SmsPlugin.php
    └── migrations/      (optional)
```
Accept both layouts: files at the archive root, or inside a single top-level folder (which is what most tools produce when zipping a folder).
```json
{
  "name": "الرسائل النصية",
  "slug": "sms",
  "description": "إرسال رسائل نصية عبر مزود خارجي",
  "version": "1.0.0",
  "requires": "^1.0",
  "namespace": "Plugins\\Sms\\",
  "main": "SmsPlugin",
  "commands": {
    "sms": "إرسال رسالة نصية"
  },
  "default_enabled": false
}
```

### Upload validation
Run all checks before extracting anything. Each failure shows a clear Arabic error that names the problem.

1. Laravel validation: `file|mimes:zip|max:5120`, plus a real MIME check with `finfo` (`application/zip`).
2. Zip-bomb protection: at most 200 entries, at most 20 MB total uncompressed, and no entry with a compression ratio above 100:1.
3. Path safety: reject entries containing `..`, a leading `/`, a backslash, a null byte, or a Windows drive prefix.
4. Reject symlinks (external attributes with mode `0120000`).
5. Skip, without error, operating-system clutter: `__MACOSX/`, `.DS_Store`, and `Thumbs.db`. They are never extracted.
6. Extension whitelist: `php`, `json`, `md`. Everything else is rejected, including `.phar`, `.phtml`, and `.htaccess`.
7. Validate `plugin.json`:
   - `name` and `description`: required, reasonable length
   - `slug`: `^[a-z][a-z0-9]{1,29}$` (lowercase letters and digits only, no separators, so it is safe in table names, callback prefixes, and `/start` payloads)
   - `version`: semver; `requires`: a valid semver constraint, satisfied by the system version in `config/platform.php`
   - `namespace`: must equal `Plugins\{StudlySlug}\` (e.g. `Plugins\Sms\` for `sms`), so two plugins can never share a namespace and no plugin can define classes in `App\`
   - `main`: a valid class name, and `src/{main}.php` must exist in the archive
   - `commands`: an object (may be empty for plugins that only use free text or scheduled tasks); each key matches `^[a-z0-9_]{1,32}$`, is not reserved (`start`, `help`), and each description is 1–256 characters (Telegram's rules)
8. Reject duplicates: the same slug, or any command already owned by another plugin. The exception is an explicit **update** of an installed plugin to a higher version.
9. Extract to a temporary directory, then move to `storage/plugins/{slug}`. Clean up on any failure.

No digital signature step (this is a single-owner system).

### Installation, update, and removal
- After extraction, verify the plugin in a **separate PHP process** (e.g. `php artisan plugin:verify {path}` run through Laravel's `Process`): it loads the main class and confirms it implements `BotPlugin` and that `commands()` matches `plugin.json`. A separate process is required because a syntax error would otherwise crash the panel request, and loading a new version of a class that is already loaded fails with a redeclaration error. If verification fails, show the error and remove the extracted files (or mark an existing plugin `broken`).
- Run plugin migrations on install and update. If a migration fails, roll back the plugin's migrations, restore the previous state, and show the error.
- **Update**: only to a higher version. Keep the previous version's folder until the new version verifies and migrates successfully; roll back automatically if it fails. Show the old and new versions and the command changes before confirming. After a successful update, call `updated()` and run `syncCommands()` for every bot that has the plugin enabled.
- **Uninstall**: disable it on every bot, call `uninstalling()`, then ask whether to also drop the plugin's tables and settings, or keep them for a later reinstall.
- The plugin page shows the plugin's `README.md`, if it has one.
- After install, update, or uninstall: clear the plugin registry cache, reset OPcache from the web process, and restart the workers (`horizon:terminate`; the process manager restarts Horizon).

### Runtime loading
- Keep a cached registry of installed plugins (slug, namespace, path, main class), rebuilt on every change.
- At boot, register a PSR-4 autoloader for each installed plugin's namespace, pointing to its `src/` path.
- Per update, the bot registers only the plugins enabled for it.

### Per-bot assignment
- Pivot `bot_plugin` (`bot_id`, `plugin_id`, `enabled`, `settings`).
- **Bot page**: all installed plugins, each with a toggle and its settings for that bot.
- **Plugin page**: choose which bots it runs on.
- When a new plugin is installed, ask: "تفعيل الإضافة لجميع البوتات الحالية؟"
- Any change calls `syncCommands()` for the affected bots (`setMyCommands` with every command from that bot's enabled plugins). Telegram allows at most 100 commands per bot, including `/start` and `/help`; block an enable that would exceed it.
- A bot only registers its enabled plugins, so a disabled command is unknown to that bot and does not appear in its menu.

## 5. Users and Conversations

### Users
- Record every Telegram user who interacts with any bot: Telegram id, first name, last name, username, language code, and Premium status. Update them on each interaction.
- Per bot, track: first seen, last seen, message count, source link (§9), and status:
  - `active`;
  - `blocked_bot`, detected from `my_chat_member` or a `403` when sending. It returns to `active` when the user starts the bot again.
  - `banned`, set by me from the panel. A banned user is ignored by that bot only.
- Groups and channels the bot is added to are recorded as chats (title, type, member status).

### Conversations
- Store **incoming** messages (text, captions, commands, callback presses, edits) and **outgoing** messages sent by the bot.
- Capture outgoing messages centrally, including edits of the bot's own messages (common with inline buttons), for example through Nutgram's API request hooks or a single wrapper around the send methods, so plugins, broadcasts, scheduled tasks, and panel replies are all recorded without plugins logging anything themselves.
- For media, store the type and Telegram `file_id` only; do not download files. The panel can fetch a preview on demand through `getFile`.
- Message retention is configurable in settings (default 90 days), pruned daily by the scheduler.

### Panel
- **Bot page → Users tab**: searchable, filterable table (name, username, tags, source, first seen, last seen, message count, status).
- **User page**: profile, the bots they use, and a per-bot chat view that looks like a real conversation (incoming and outgoing on opposite sides, timestamps, media placeholders, edits marked). Paginate older messages on scroll.
- **Reply from the panel**: send a message to the user as the bot from the chat view. Handle `403` (blocked) with a clear message.
- **Ban / unban** per bot.

## 6. Reliability and Operations

### Flood control
- Per bot, limit how many updates a single user can send per minute (default 20, configurable per bot).
- A user who exceeds the limit is ignored for a cooldown period (default 60 seconds, configurable). Reply once with a short Arabic notice, not to every ignored message. Ignored messages are still recorded and marked as rate-limited.
- Use Laravel's `RateLimiter` on Redis. My own Telegram account is exempt.
- Users who hit the limit repeatedly are marked in the users table. I decide manually whether to ban them.

### Maintenance mode (per bot)
- A toggle that keeps the webhook active but answers every message with a configurable maintenance message instead of running plugins.
- Messages received during maintenance are still recorded.
- My own Telegram account keeps using the bot normally during maintenance, for testing.
- Scheduled tasks are skipped for a bot in maintenance. A scheduled broadcast that falls due during maintenance waits and starts when maintenance ends; the broadcast page shows that it is waiting.
- Maintenance is clearly visible on the bot list and the bot page.

### Alerts
- In settings: choose one of my bots as the **alerts bot**, and set my Telegram user id (also used for test sends, the maintenance bypass, and the flood-control exemption). A "send test alert" button confirms it works.
- Send an alert when:
  - a plugin throws an exception (grouped: at most one alert per plugin per 10 minutes, with the number of occurrences);
  - a bot's webhook reports an error or a growing pending update count (checked every 5 minutes through `getWebhookInfo`);
  - failed jobs appear, or the `updates` queue backlog exceeds a threshold;
  - a health check fails (§8);
  - a scheduled plugin task fails;
  - a broadcast finishes (with its final counts);
  - a backup fails;
  - a plugin is installed, updated, or uninstalled.
- Alerts are concise, in Modern Standard Arabic, and link to the relevant panel page. Each alert type can be turned on or off.
- If the alerts bot itself is paused or failing, fall back to writing the alert to the log and showing it on the overview page.

### Backups
- Use `spatie/laravel-backup`: a daily backup of the database and `storage/plugins`, with a retention policy (7 daily, 4 weekly).
- Store locally, with optional S3-compatible remote storage configured from `.env`.
- The panel lists backups (size, date) with download and "back up now".
- The README must state clearly that `APP_KEY` is required to decrypt bot tokens and plugin secrets in a restored backup, so it must be stored safely outside the server. Document the full restore procedure.

### Queues (Laravel Horizon)
- Separate queues: `updates` (highest priority), `default`, `broadcasts` (throttled), and `exports`, so a large broadcast or export never delays normal replies.
- Configure sensible timeouts, retries, and backoff per queue. A failed update job must not be retried in a way that sends duplicate replies.
- The Horizon dashboard is protected by the same admin login and linked from the panel navigation.

## 7. Broadcasts

- Compose a message for one bot: text (Telegram HTML formatting, validated before sending), an optional photo, and optional inline URL buttons.
- Upload the photo to Telegram once (with the first send) and reuse the returned `file_id` for all other recipients.
- Recipients are users in private chats only. Audience filters: status `active` only (always), last seen within N days, language code, and tags (include and exclude). Show the recipient count before sending.
- **Preview** in the panel, and **send a test** to my own Telegram account first.
- Send now, or **schedule** for a date and time in the bot's time zone.
- Delivery runs on the `broadcasts` queue, throttled to stay under Telegram's limits (about 25 messages per second per bot, leaving room for normal replies). Respect `429` by waiting `retry_after`. A `403` marks the user as `blocked_bot`.
- Recipients are fixed when sending starts, and each recipient is sent to at most once, even if jobs are retried.
- A progress page shows sent / failed / blocked counts live, with **pause, resume, and cancel**.
- Broadcast messages appear as outgoing messages in each user's conversation.

## 8. Insight

### Command statistics
- Per bot, plugin, and command: executions, errors, and average and p95 response time.
- Build daily rollups on a schedule, before old log entries and messages are pruned, so charts stay fast and history outlives the raw data:
  - `command_stats_daily`: per bot, plugin, and command;
  - `bot_stats_daily`: per bot: active users, new users, incoming and outgoing messages.
- Overview page: most-used commands, error rate over time, and active users per day.
- Plugin page and bot page: their own stats, with a period selector (7, 30, 90 days).
- Charts are simple and quiet, following §12.

### Update log
- Every processed update: bot, chat, user, plugin, command, duration, result, and error (if any). Pruned after 30 days with `Prunable`.
- A filterable page (bot, plugin, result, date). Clicking an entry shows the full error and stack trace.

### Audit log
- Record every panel action: plugin installed / updated / uninstalled / enabled / disabled / settings changed; bot added / activated / paused / maintenance toggled / token replaced / deleted / restored; user banned / unbanned / tagged; broadcast created / sent / cancelled; export created; settings changed; login, failed login, and 2FA changes.
- Each entry stores the action, target (type and id), before and after values where relevant (never secrets), IP address, user agent, and time.
- Build the audit infrastructure in phase 1 so every later feature records its actions from the start.
- A read-only page, filterable by action, target, and date. Entries cannot be edited or deleted from the panel.

### System health
- A page showing: Horizon status, last scheduler run, Redis and database connectivity, disk space, failed job count, last successful backup, and each bot's webhook status.
- Each check shows its status indicator (§12) and when it was last checked. Checks run every 5 minutes; a failure triggers an alert.
- Keep Laravel's `/up` endpoint for external uptime monitors.

## 9. Growth and Developer Tools

### Bot simulator
- A chat-style simulator on each bot page: type messages or commands, press inline buttons, and see the bot's replies, without opening Telegram.
- It builds fake updates from a test user and runs them synchronously through the real pipeline (§3), but intercepts every outgoing API call instead of sending it to Telegram (Nutgram's testing utilities may help), and renders the result: text with formatting, buttons, and media placeholders.
- Simulated traffic is fully isolated: it is not saved to real conversations or users, not counted in stats or logs, and never reaches a real user. Plugin side effects to external services are the plugin's responsibility; `PluginContext` exposes `isSimulation()` so a plugin can skip them.
- Under each reply, show the plugin that handled it, the execution time, and any exception with its stack trace.

### Start-link tracking
- Create tracking links per bot: a name (e.g. "إنستغرام") and a payload, producing `https://t.me/{username}?start={payload}` with a copy button.
- Tracking payloads use the reserved prefix `src_`, followed by a short code. Telegram allows only `A-Z`, `a-z`, `0-9`, `_`, and `-` in a start payload, up to 64 characters; validate this. Plugin payloads use the `{slug}_` prefix (§4).
- When a new user starts the bot through a link, record it as their source for that bot. Only the first source counts.
- Per link: new users, and how many are still active after 7 and 30 days.

### User tags
- Tags are per bot, with a name and a color from a small, restrained palette.
- Add tags manually from the panel (one user or a bulk selection), or from plugins through `PluginContext`. A tag a plugin uses that does not exist yet is created automatically with a neutral color.
- Filter the users table by tags, and use tags in broadcast audiences.

### Scheduled plugin tasks
- Tasks declared through `HasScheduledTasks` run per bot, only where the plugin is enabled and the bot is active and not in maintenance.
- They run through Laravel's scheduler and the `default` queue, in the bot's time zone, without overlapping runs of the same task for the same bot.
- The plugin page lists each task with its schedule, last run, next run, result, and a "run now" button. Failures are logged and trigger an alert.

### Data export
- Export users (with tags, source, status, and dates) and conversations (one user or a whole bot, within a date range) to CSV and Excel. CSV files are UTF-8 with a BOM, so Excel displays Arabic correctly.
- Exports run on the `exports` queue. The file appears in the panel when ready, downloads require login, and files are deleted after 24 hours.
- Every export is recorded in the audit log.

### Global search (Ctrl+K / ⌘K)
- A command palette on every page: search bots, plugins, users (by name, username, or Telegram id), and message text.
- Quick actions such as "ربط بوت", "رفع إضافة", and "حالة النظام".
- Use a full-text index for message search so it stays fast with large message tables.
- Normalize Arabic for search, in both the stored search text and the query: strip diacritics and tatweel, and unify alef forms (أ إ آ → ا), taa marbuta (ة → ه), and alef maqsura (ى → ي).
- Fully keyboard-driven, RTL-correct, and styled according to §12.

### Developer commands
- `php artisan plugin:make {Name}`: scaffold a plugin folder with `plugin.json`, a `BotPlugin` class, and a test stub.
- `php artisan plugin:build {slug}`: validate a plugin folder with the same rules as the upload and package it into a ready-to-upload ZIP.
- `php artisan bot:sync {bot?}`: re-set webhooks and commands.
- `php artisan bot:poll {bot}`: run one bot with long polling for local development without a public URL. This temporarily removes the bot's webhook; the command warns before doing so and restores the webhook when it exits.
- Ship one **example plugin** as a reference: `/ping` with an inline button, a short two-step conversation, one setting, one scheduled task, and a `/start` payload. Extend it as each related feature lands, so it always demonstrates everything available.
- `docs/plugins.md`: how to write a plugin, covering the contract, `PluginContext`, callbacks, conversations, free-text routing, `/start` payloads, settings, scheduled tasks, lifecycle hooks, tags, simulation mode, migrations and table prefixes, packaging, and the no-Composer-dependencies rule.

## 10. Database

The minimum schema. Add indexes for every foreign key and for every column used in filters or sorting. Use foreign keys with deliberate `on delete` behavior.

- Telegram ids (`telegram_id`, `telegram_chat_id`, `telegram_message_id`) are **signed 64-bit integers** (`bigint`): user ids exceed 32 bits and group chat ids are negative.
- Columns named `telegram_user_id` are foreign keys to `telegram_users.id` (the internal id), not Telegram's own id.


- `bots`: id, uuid, token (encrypted), telegram_id (unique), username, name, photo_path, secret, status (`active`/`paused`), welcome_message, maintenance (bool), maintenance_message, flood_limit_per_minute, flood_cooldown_seconds, timezone, timestamps, soft deletes
- `plugins`: id, slug (unique), name, description, version, namespace, main_class, path, default_enabled, status (`installed`/`broken`), error, timestamps
- `plugin_commands`: plugin_id, command (unique), description
- `bot_plugin`: bot_id, plugin_id, enabled, settings (encrypted JSON), handles_free_text (bool), free_text_priority, timestamps; unique (bot_id, plugin_id)
- `telegram_users`: id, telegram_id (unique), first_name, last_name, username, language_code, is_premium, timestamps
- `bot_user`: bot_id, telegram_user_id, status, source_link_id (nullable), first_seen_at, last_seen_at, message_count, rate_limited_count; unique (bot_id, telegram_user_id)
- `chats`: id, bot_id, telegram_chat_id, type (`private`/`group`/`supergroup`/`channel`), title, member_status, timestamps; unique (bot_id, telegram_chat_id)
- `messages`: id, bot_id, chat_id, telegram_user_id (nullable), direction (`in`/`out`), source (`plugin`/`broadcast`/`panel`/`task`/`system`), telegram_message_id, type, text, search_text (normalized, §9), file_id, payload (JSON), is_edited, is_rate_limited, created_at; index (bot_id, chat_id, created_at); full-text index on search_text
- `tags`: id, bot_id, name, color; unique (bot_id, name)
- `bot_user_tag`: bot_id, telegram_user_id, tag_id; unique (bot_id, telegram_user_id, tag_id)
- `start_links`: id, bot_id, name, payload; unique (bot_id, payload)
- `broadcasts`: id, bot_id, content (JSON), filters (JSON), status (`draft`/`scheduled`/`sending`/`paused`/`completed`/`cancelled`), scheduled_at, total, sent, failed, blocked, started_at, finished_at, timestamps
- `broadcast_recipients`: broadcast_id, telegram_user_id, status, error, sent_at; unique (broadcast_id, telegram_user_id)
- `plugin_task_runs`: id, bot_id, plugin_id, task, status, duration_ms, error, ran_at
- `update_logs`: id, bot_id, chat_id, telegram_user_id, plugin_id, command, result, duration_ms, error, created_at
- `command_stats_daily`: date, bot_id, plugin_slug (`system` for `/start`, `/help`, and unknown commands), command, executions, errors, avg_ms, p95_ms; unique (date, bot_id, plugin_slug, command)
- `bot_stats_daily`: date, bot_id, active_users, new_users, messages_in, messages_out; unique (date, bot_id)
- `audit_logs`: id, action, target_type, target_id, changes (JSON), ip, user_agent, created_at
- `exports`: id, type, filters (JSON), status, file_path, expires_at, timestamps
- `settings`: key (unique), value (JSON); encrypt values that are secret

Received `update_id`s for deduplication can live in Redis with a TTL of a few days instead of a table.

## 11. Security

This is a single-owner system, so keep security simple but correct:

- One admin account, created by an artisan command or seeder from `.env`. No registration or password reset routes.
- Two-factor authentication (TOTP) on the admin account, with recovery codes. Use Filament's built-in multi-factor authentication if the installed version provides it.
- Rate limiting on login.
- HTTPS only (required by Telegram webhooks). Secure, HTTP-only session cookies.
- Never log tokens, plugin secrets, or the webhook secret. Mask them in exceptions and logs.
- Do not add enterprise features I did not ask for (roles, teams, SSO).

## 12. Design

The panel must have its own visual identity. It must not look like a generic admin template, a default Filament install, or a typical AI-generated dashboard. The direction below is deliberate; follow it, and if something in it does not work in practice, propose an alternative in the same spirit instead of falling back to defaults.

### Concept
This is a private control desk for one person running several bots. The **bots are the main subject**, so the layout is organized around them, and each bot has a strong, recognizable identity. The visual language draws on **square Kufic geometry**: an architectural, grid-based Arabic script tradition. It is used with restraint, as structure and identity, never as decorative patterns or ornament.

### Color
A cool, mineral palette. No cream or warm off-white, no Telegram blue, no purple, no gradients.

| Token | Light | Dark | Use |
|---|---|---|---|
| `ink` | `#1D2B2A` | `#E4E9E5` | Main text |
| `ink-muted` | `#5B6B68` | `#9AA8A4` | Secondary text |
| `paper` | `#EDF0EC` | `#141E1D` | Page background |
| `surface` | `#F8FAF7` | `#1B2726` | Panels, tables |
| `line` | `#CDD5CF` | `#2C3A38` | Dividers, field borders |
| `saffron` | `#A8761F` | `#D4A24C` | The single accent |

- The accent (`saffron`) is rare: the active navigation item, the primary action on a page, focus rings, and the main series in charts. Never as a large background fill.
- Status colors are separate from the accent and used only for status: success `#2F7550`, warning `#A35F00`, danger `#B02A20`, neutral `ink-muted` (each with a dark-mode variant of the same hue that passes contrast).
- All text and status colors must pass WCAG AA in both modes. Adjust the exact values if they fail, keeping the hue and character.

### Typography
- **Noto Kufi Arabic** for page titles, section titles, bot names, and large numbers. Its geometric construction carries the identity.
- **Noto Sans Arabic** for body text, tables, forms, and the chat view.
- A monospace face only for things that are literally code: tokens, commands, payloads, and stack traces. Not for general labels, dates, or numbers.
- Both Arabic families are OFL-licensed and self-hosted, with only the weights actually used.
- A modular type scale (ratio around 1.2) with a body size of 15–16px. Arabic needs more line height than Latin text: about 1.7 for body and 1.3 for titles.
- Western digits with tabular figures in tables and stats, so columns of numbers align.
- Keep lines of running text under about 75 characters.

### Signature element: the bot mark
Each bot gets a generated **mark**: a small square tile drawn as square-Kufic-style geometry on a fixed grid (e.g. 5×5), derived deterministically from the bot's username, in `ink` on `surface` with one cell in the accent.

- It is generated as SVG, the same every time for the same bot, and distinct between bots.
- It appears everywhere a bot is referenced: navigation, lists, the bot page header, the simulator, alerts in the panel, and the global search.
- It is the one bold element of the design. Everything around it stays quiet.

### Layout
- RTL, with the navigation on the right. The navigation lists the **bots** first (each with its mark, name, and a status indicator), then the system sections (plugins, broadcasts, users, logs, health, settings). On a phone, it collapses into a drawer.
- Content is start-aligned (right-aligned in RTL). Nothing is centered except empty states.
- Detail pages (bot, plugin, user) use a main column plus a narrow side column for key facts and actions, which stacks below the main column on small screens.
- Tables are the main way information is shown: full width, comfortable row height, sticky headers, and clear sorting. On a phone, each row becomes a compact stacked item.
- Corner radius follows hierarchy instead of one value everywhere: about 3px for inputs and buttons, 6px for panels, and larger, softer radii only for chat bubbles.
- No shadows on panels or tables; separation comes from `paper` versus `surface` and from spacing. Only floating layers (menus, dialogs, the search palette) get a single subtle shadow.
- A spacing scale based on 4px, used consistently.
- Status indicators are a small square in the status color (echoing the bot mark's grid) followed by a word, such as "يعمل" or "متوقف مؤقتاً". Color is never the only signal.

### Chat view and simulator
These are the screens closest to the product's subject, so they get extra care:
- Incoming messages on one side, bot messages on the other, with the bot's mark beside its messages.
- Inline keyboards rendered as real button rows, formatting (bold, italic, code, links) rendered as Telegram would, and media shown as tidy placeholders with type and size.
- Dates group the conversation; times are shown quietly.
- This is the one place with an orchestrated motion: a new message arrives with a short, soft entrance. Elsewhere, motion only responds to actions (opening, expanding, confirming), and `prefers-reduced-motion` turns it off.

### Avoid
These are the common signs of a templated or generated interface:
- Rows of identical cards with big icons and one large number each at the top of pages
- Gradients, glows, glassmorphism, and colored shadows
- One border radius and one soft grey shadow on everything
- Emoji in the interface
- Small labels above every heading, and metadata strings joined with middle dots (`A · B · C`)
- Arrows appended to button and link text
- Highlighting one word of a title in a different color or weight
- Decorative numbering (01, 02, 03) on content that is not a sequence
- Entrance animations on every section and hover effects on every row
- Generic marketing phrases such as "مرحباً بك في لوحة التحكم الذكية" or "أطلق العنان لقوة..."

### Copy
- All interface text in concise, correct **Modern Standard Arabic**. No colloquial Arabic, no filler, no exclamation marks.
- Name things by what I do, not by how the system works: "إيقاف البوت مؤقتاً", not "حذف الـ Webhook".
- Actions keep the same verb through the whole flow: the button "تثبيت الإضافة" leads to the confirmation "تم تثبيت الإضافة".
- Consistent terminology: "إضافة" always means a plugin and "أمر" a command. Because "إضافة" is reserved for plugins, adding a bot is called "ربط بوت", never "إضافة بوت".
- Errors say what happened and how to fix it, without apologizing. Empty states give one short, useful sentence and a single action.
- Destructive actions use a confirmation that states exactly what will be lost.
- All strings in Laravel translation files (`lang/ar`), never hardcoded.

### Implementation and review
- Build the design as a custom Filament theme with the tokens above defined once (CSS variables and the Tailwind theme), used everywhere, and never hardcoded in components. If Filament cannot reach this design in some area, tell me and propose a solution instead of accepting its default look.
- In phase 1, build an internal **style page** (visible only when logged in) that shows the tokens, type scale, bot marks for several sample usernames, buttons, form fields, a table, status indicators, an empty state, a dialog, and a short chat sample, in light and dark mode. This is a checkpoint: I approve it before any other page is built.
- At the end of each phase that adds or changes pages, take screenshots (desktop and phone, light and dark) and review them yourself against this section before showing me. Fix anything that drifts toward the "Avoid" list.

### Pages
1. **Overview**: what needs my attention first (errors, failing webhooks, bots in maintenance, running broadcasts), then activity: updates in the last 24 hours, most-used commands, and active users per day. Written as a calm summary with a few compact charts, not a wall of stat cards.
2. **Bots**: list (mark, name, status, maintenance, webhook health); "ربط بوت" by token. Bot page with tabs: overview and stats, plugins and their settings, users, simulator, start links, tags, settings (welcome message, free-text priority, maintenance, flood limits, time zone, token).
3. **Plugins**: list; upload and update; plugin page with its README, the bots it runs on, settings, scheduled tasks, stats, and uninstall.
4. **Broadcasts**: list, compose with preview and test send, audience, schedule, live progress.
5. **Users**: all Telegram users across bots, with filters, tags, source, export, user page, and per-bot chat view.
6. **Update log**: filterable, with error details.
7. **Audit log**: read-only and filterable.
8. **System health**: all checks, with a link to Horizon.
9. **Backups**: list, download, back up now.
10. **Settings**: account, 2FA, my Telegram user id, alerts bot and alert types, message retention, default time zone, the "unknown command" reply.

The global search palette (Ctrl+K / ⌘K) is available on every page and shows bot marks next to bots.

## 13. Engineering Standards

- Clean architecture: thin controllers and Filament resources; business logic in services and single-purpose action classes (e.g. `AddBot`, `InstallPlugin`, `SendBroadcast`). Suggested core services: `TelegramApi`, `PluginValidator`, `PluginInstaller`, `PluginRegistry`, `UpdatePipeline`.
- One Telegram API client for everything outside Nutgram's handlers, with timeouts, retries for transient errors, `429` handling, and typed exceptions.
- `declare(strict_types=1)`, typed properties and return types, PHP enums for every status, value objects where they add clarity.
- Database transactions for multi-step writes. Queued jobs are idempotent.
- Eager loading to avoid N+1 queries, and pagination everywhere lists can grow.
- Larastan passes at a high level with no baseline of ignored errors.
- No placeholder code, no TODOs left behind, no commented-out blocks, no dead code.

### Tests (Pest)
Write tests alongside each feature, not at the end. At minimum, cover:
- Bots: token validation and `getMe` (fake HTTP), duplicate and restore, activate / pause / delete / replace token.
- Webhook: secret verification, response codes, deduplication, per-chat ordering, paused and maintenance behavior.
- Plugin validation: one malicious or invalid ZIP per rule (path traversal, symlink, zip bomb, bad extension, bad namespace, bad or reserved command, duplicate command, missing main class, incompatible `requires`), plus valid archives with a top-level folder and with macOS clutter. Generate the archives during the tests instead of committing them, especially the zip bomb.
- Routing: `/start` payload routing, `/help` generation, free-text priority and active conversations, unhandled callbacks are answered, commands addressed to other bots, silence in groups.
- Plugins: install, isolated verification (syntax error, wrong interface, update of an already-loaded class), migration failure rollback, update with rollback, uninstall, required settings gate, broken plugin handling, per-bot registration, `syncCommands`, callback prefix enforcement, table prefix enforcement, exception isolation.
- Users and messages: user upsert, incoming and outgoing capture from every source, `blocked_bot` detection and recovery, per-bot bans.
- Operations: flood control and owner exemption, maintenance with owner bypass, alert grouping and fallback, broadcast throttling, `429` / `403` handling, and send-at-most-once.
- Insight and tools: stats rollups, audit entries for each panel action, simulator isolation, start-link attribution, tag filters, scheduled task rules, export generation and expiry.

## 14. Documentation and Deployment

- `README.md`: requirements, local setup with Sail, `.env` keys, creating the admin account, local testing with `bot:poll` or a tunnel, running tests and static analysis. Note that webhooks are built from `APP_URL`, so `bot:sync` must be run after changing the domain.
- Deployment notes for a single VPS: PHP-FPM and Nginx with HTTPS, Supervisor for Horizon, cron for the scheduler, Redis, PHP upload limits matching the plugin size limit, OPcache settings, and a zero-downtime deploy sequence (migrate, cache config / routes / views, terminate Horizon).
- Backup and restore procedure, including the `APP_KEY` warning (§6).
- `docs/plugins.md` (§9), `docs/PROGRESS.md`, and `docs/DECISIONS.md` (§0).

## 15. Phases and Checkpoints

Stop after each phase: summarize what was done, show Pest, Larastan, and Pint results, update `PROGRESS.md`, and wait for approval. Audit entries (§8) are recorded by each feature as it lands, since the audit infrastructure exists from phase 1. When the alert system is built in phase 7, wire up alerts for the earlier features too; after that, each new feature adds its own alerts.

1. **Foundation**: Laravel, Sail, packages, CI, admin auth with 2FA, audit log infrastructure, settings storage, translation files, the design tokens, custom Filament theme, Arabic RTL layout, bot mark generator, and the style page (§12). Stop for my approval of the style page before continuing.
2. **Bots**: add by token, lifecycle actions, webhook route, deduplication, ordered queued processing, update pipeline skeleton, `/start` and `/help`, a temporary built-in `/ping` proving the flow end to end (removed in phase 3 when the example plugin takes over), `bot:sync` and `bot:poll`.
3. **Plugin core**: contracts, `PluginContext`, command and callback enforcement, free-text routing, `/start` payload routing, registry and runtime loading, example plugin, `plugin:make` and `plugin:build`.
4. **Plugin upload**: validator with all fixtures, isolated verification (`plugin:verify`), installer, update with rollback, uninstall, migrations, lifecycle hooks.
5. **Per-bot assignment**: toggles on both pages, `default_enabled`, `syncCommands`, plugin settings and the required-settings gate, free-text priority.
6. **Users and conversations**: user tracking, message capture from all sources, Arabic search normalization, users tab, user page, chat view, reply from the panel, bans, tags, retention.
7. **Operations**: flood control, maintenance mode, alerts, backups, Horizon queue configuration.
8. **Broadcasts**: composer, audience filters, preview and test, scheduling, throttled delivery, progress controls.
9. **Insight**: update log page, stats rollups and charts, audit log page, system health.
10. **Growth and tools**: simulator, start links, scheduled plugin tasks, exports, global search.
11. **Polish**: overview page, empty states, responsive and dark mode review, accessibility pass (contrast, focus, keyboard, reduced motion), a full screenshot review against §12, and final documentation.

Start with §0: answer with your questions, structure, packages, and approach to the hard parts. Do not write code until I approve.
