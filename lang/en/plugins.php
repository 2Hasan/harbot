<?php

/*
|--------------------------------------------------------------------------
| Plugin packages and installs (§4).
|--------------------------------------------------------------------------
|
| Shown to the owner in the panel and in the artisan commands.
|
*/

return [

    'errors' => [
        'not_zip' => 'The file is not a valid ZIP archive.',
        'too_many_entries' => 'The archive contains more than :max files.',
        'too_large' => 'The files exceed :max MB after extraction.',
        'compression_ratio' => 'One of the files has an unreasonable compression ratio, which suggests a disguised compressed file.',
        'unsafe_path' => 'The archive contains an unsafe file name: :name',
        'symlink' => 'The archive contains a symbolic link, which is not allowed: :name',
        'forbidden_extension' => 'The file extension is not allowed: :name. Only php, json, and md are allowed.',
        'no_manifest' => 'The archive has no plugin.json at its root or inside a single folder.',
        'manifest_invalid' => 'The plugin.json file is not valid: :reason',
        'already_installed' => 'This plugin is already installed, version :version. To update it, upload a higher version.',
        'not_newer' => 'Version :new is not higher than the installed version :old. An update accepts only a higher version.',
        'not_installed' => 'This plugin is not installed, so it cannot be updated.',
        'command_taken' => 'The command /:command already exists in another plugin.',
        'verification_failed' => 'The plugin check failed in a separate process: :reason',
        'unprefixed_table' => 'The plugin created a table that does not start with plugin_:slug_, which is not allowed: :table',
        'migration_failed' => 'The plugin migrations failed and were rolled back: :reason',
        'rollback_failed' => 'The plugin migrations could not be rolled back, because the migration file :name is missing.',
        'broken' => 'The plugin is disabled: :reason',
        'needs_setup' => 'It cannot be enabled before the required settings are filled in: :fields.',
        'needs_shared_setup' => 'Fill in :fields on the plugin page first. Those settings apply to every bot.',
        'settings_rejected' => 'The plugin did not accept these settings.',
        'settings_check_failed' => 'The plugin could not check the settings. Try again in a moment.',
        'command_limit' => 'It cannot be enabled: the bot would exceed the limit of :limit commands in the Telegram menu.',
        'no_free_text' => 'This plugin does not receive free-text messages.',
    ],

    'status' => [
        'installed' => 'Installed',
        'broken' => 'Stopped by an error',
        'removed' => 'Uninstalled',
        'needs_setup' => 'Needs setup',
    ],

    'panel' => [
        'empty_help' => 'Upload a plugin package (ZIP) to give your bots new commands.',
        'navigation' => 'Plugins',
        'singular' => 'plugin',
        'upload' => 'Upload plugin',
        'package' => 'Plugin file (ZIP)',
        'name' => 'Name',
        'version' => 'Version',
        'status' => 'Status',
        'reason' => 'Reason',
        'uninstall' => 'Uninstall',
        'uninstall_help' => 'The plugin is removed from every bot. Its tables and data are kept unless you choose to delete them.',
        'drop_data' => 'Also delete its tables and settings',
        'empty' => 'No plugins installed yet',
        'bot_title' => 'Plugins',
        'enable' => 'Enable',
        'disable' => 'Disable',
        'settings' => 'Settings',
        'free_text' => 'Free-text messages',
        'priority' => 'Priority',
        'on' => 'On',
        'off' => 'Off',
        'needs_setup' => 'Needs setup',
        'ready' => 'Ready',
        'enable_all' => 'Enable for all current bots',
        'enable_all_question' => 'Enable the plugin for all current bots?',
        'readme' => 'Description',
        'bots_title' => 'Bots',
        'save' => 'Save',
        'shared_settings' => 'Settings for all bots',
        'shared_settings_help' => 'These apply to every bot the plugin runs on. Settings for a single bot are on that bot\'s page.',
        'settings_of' => 'Settings: :name',
        'secret_saved' => 'A value is saved. Leave this empty to keep it.',
        'secret_new' => 'Stored encrypted, and never shown again.',
        'clear_secret' => 'Remove the saved value of :field',
        'details' => 'Details',
        'commands' => 'Commands',
        'no_settings' => 'None',
    ],

    'notifications' => [
        'installed' => 'The plugin :name was installed, version :version.',
        'updated' => 'The plugin :name was updated to version :version.',
        'uninstalled' => 'The plugin :name was uninstalled.',
        'uninstalled_with_data' => 'The plugin :name was uninstalled, along with its data and tables.',
        'enabled' => 'The plugin was enabled on the bot.',
        'disabled' => 'The plugin was disabled on the bot.',
        'settings_saved' => 'Settings saved.',
        'free_text_saved' => 'The free-text setting was saved.',
        'enabled_for_all' => 'The plugin was enabled on :enabled bots. It was not enabled on :skipped because of their settings or the limit.',
    ],

];
