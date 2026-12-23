# Writing a plugin for Harbot

A plugin adds commands, buttons, conversations, free-text handling, settings, and scheduled tasks to any bot. It is a folder with a `plugin.json` manifest and a `src/` folder of PHP. There are no Composer dependencies: a plugin uses only what Harbot provides.

The example in `examples/plugins/example` shows every feature below in one place.

## Layout

```
my-plugin/
  plugin.json          the manifest
  README.md            shown on the plugin page in the panel
  src/
    MyPlugin.php       the class that implements BotPlugin
    migrations/        optional: database migrations
```

`plugin.json`:

```json
{
  "name": "إضافتي",
  "slug": "myplugin",
  "description": "وصف قصير يظهر في اللوحة",
  "version": "1.0.0",
  "requires": "^1.0",
  "namespace": "Plugins\\Myplugin\\",
  "main": "MyPlugin",
  "commands": {
    "hello": "يرحب بالمستخدم"
  }
}
```

- `slug`: lowercase letters and digits, 2 to 30 characters. It is the prefix of every callback and table this plugin owns.
- `requires`: the Harbot versions the plugin supports, as a Composer-style constraint.
- `namespace` and `main`: the class the registry loads from `src/`.
- `commands`: the commands the plugin declares. Only these may be registered.

Create a working skeleton with `php artisan plugin:make myplugin`, check it with `php artisan plugin:verify path/to/my-plugin`, and package it with `php artisan plugin:build myplugin`.

## The contract

Every plugin implements `App\Plugins\Contracts\BotPlugin`:

```php
public function commands(): array;                        // ['hello' => 'يرحب بالمستخدم']
public function register(Nutgram $bot, PluginContext $context): void;
```

`register` runs once per bot the plugin is enabled on. It adds handlers to `$bot`. The client refuses anything the manifest does not declare: a command that is not in `commands()`, a callback whose data does not start with the slug, or a catch-all listener.

## Callbacks and buttons

Callback data must start with `{slug}:`, for example `myplugin:confirm`. A callback the handler leaves unanswered is answered by Harbot, so the button stops spinning.

```php
$bot->onCallbackQueryData('myplugin:confirm', function (Nutgram $bot) {
    $bot->answerCallbackQuery(text: 'تم');
});
```

## Conversations

`$context->startConversation(callable $step)` keeps the next message from the same user in this plugin's hands. End it with `$context->endConversation()`. A conversation lasts 12 hours unless it ends earlier.

## Free text

A plugin that implements `HasFreeText` receives free text, but only where the owner has turned that on for the bot. `onFreeText(string $text, Nutgram $bot, PluginContext $context): bool` returns `true` to stop the chain. Plugins are asked in priority order. An exception counts as handled.

## /start payloads

A plugin that implements `HasStartPayload` receives `/start {slug}_{payload}`. The prefix is stripped before `onStart($payload, $bot, $context)` is called. The `src_` prefix is reserved for start-link tracking, so a plugin never uses it.

## Settings

A plugin that implements `HasSettings` declares `settings()`: a list of fields, each a plain array.

| Key | Meaning |
|---|---|
| `key` | Lowercase letters, digits, and underscores, starting with a letter. Unique within the plugin. |
| `type` | `text` (the default), `textarea`, `number`, `bool`, `select`, or `url`. |
| `label` | A string, or one string per language: `['en' => 'API key', 'ar' => 'مفتاح الخدمة']`. The panel shows the owner's language, then English. |
| `help`, `placeholder` | Optional. A string, or one string per language. |
| `required` | `true` keeps the plugin off on a bot until the field has a value. A `default` counts as a value. |
| `secret` | `true` for an API key, a token, or a password. Only a `text` field can be secret. It is stored encrypted, never shown again, and never logged. |
| `default` | The value read while nothing is saved. |
| `options` | For `select`: each value with its label, for example `['eu' => 'Europe', 'us' => ['en' => 'United States', 'ar' => 'الولايات المتحدة']]`. |
| `scope` | `bot` (the default): set on each bot's page. `plugin`: set once on the plugin's page and shared by every bot. |

An API key for an outside service is usually the same for every bot, so declare it with `'scope' => 'plugin'` and `'secret' => true`:

```php
public function settings(): array
{
    return [
        [
            'key' => 'api_key',
            'type' => 'text',
            'label' => ['en' => 'API key', 'ar' => 'مفتاح الخدمة'],
            'help' => ['en' => 'From your account page at the service.', 'ar' => 'من صفحة حسابك في الخدمة.'],
            'required' => true,
            'secret' => true,
            'scope' => 'plugin',
        ],
        [
            'key' => 'reply_language',
            'type' => 'select',
            'label' => ['en' => 'Reply language', 'ar' => 'لغة الرد'],
            'options' => ['ar' => 'العربية', 'en' => 'English'],
            'default' => 'ar',
        ],
    ];
}
```

Read a value with `$context->setting('api_key')`. It returns the bot's value or the shared one, with a secret decrypted. While nothing is saved, it returns the second argument, then the field's `default`.

A secret left empty in the form keeps the saved value. An optional secret has a box under it that removes the saved value.

A bot cannot enable the plugin while a required field is empty. Until then, the plugin list and the bot page show "Needs setup", and enabling it says which fields to fill and where.

### Checking the values

Implement `ValidatesSettings` to check the values before they are saved, for example by calling the service with the new key:

```php
public function validateSettings(array $values, ?Bot $bot): array
{
    // Call the service with $values['api_key'], then:
    return $accepted ? [] : ['api_key' => 'The service did not accept this key.'];
}
```

Return a message for each wrong field, keyed by the field's key. While any message is returned, nothing is saved and the form stays open with the messages. `$values` holds every setting as it would be after the save, with secrets decrypted. `$bot` is the bot whose page the form is on, or `null` on the plugin's page. An exception counts as a refusal. It is logged, with the secret values masked.

`plugin:verify` checks the declaration, so a package with an unknown type, a repeated key, or a `select` without options is refused, with the reason.

## Scheduled tasks

A plugin that implements `HasScheduledTasks` declares `tasks()`:

```php
public function tasks(): array
{
    return [
        'daily-report' => [
            'cron' => '0 9 * * *',
            'handler' => fn (PluginContext $context) => $context->log('تقرير'),
        ],
    ];
}
```

The cron expression is read in the bot's time zone. A task runs only where the plugin is enabled, the bot is active, and the bot is not in maintenance. Two runs of the same task for the same bot never overlap. A failed run is recorded, logged without the token, and reported to the owner. The plugin page shows each task's next run and last result, and a button runs it now.

## Lifecycle hooks

Implement `HasLifecycle` to run code at these moments: `installed()`, `updated(string $fromVersion)`, `uninstalling()`, `enabledFor(PluginContext $context)`, and `disabledFor(PluginContext $context)`. A hook that throws stops the change and is reported.

## Tags

`$context->addTag('vip')` puts a tag on the user talking to the bot, and `$context->removeTag('vip')` takes it off. A tag that does not exist yet is created with the neutral color. Both return `false` when the user is not known to the bot.

## Simulation

The bot simulator on the bot page runs messages through the real pipeline without sending anything to Telegram, and nothing it does is recorded. A plugin that calls an outside service should check `$context->isSimulation()` first and skip the call during a simulated turn.

## Database

A plugin's migrations live in `src/migrations`. Every table a plugin creates must start with `plugin_{slug}_`, for example `plugin_myplugin_orders`. A migration that creates any other table is rolled back and the install is reported as broken. Use the `PluginTable::prefix($slug)` helper to build the name.

## Packaging and installing

`php artisan plugin:build myplugin` produces a ZIP with the plugin's files at its root. Install it from the Plugins page in the panel, or with `php artisan plugin:install path/to/package.zip`. An update needs a higher `version`. Removal keeps the plugin's data unless you ask for it to be dropped.

Harbot checks the package before it extracts anything: the ZIP, the size and compression limits, the paths, the symbolic links, and the allowed extensions (`php`, `json`, `md`). It then loads the candidate in a separate process and checks its class and commands.
