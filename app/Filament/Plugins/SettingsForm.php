<?php

declare(strict_types=1);

namespace App\Filament\Plugins;

use App\Plugins\PackageException;
use App\Plugins\PluginSettings;
use App\Plugins\SettingField;
use App\Plugins\SettingsRejected;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;

/**
 * The form for a plugin's settings (§4): on the bot page for one bot, and on the plugin page for every bot.
 */
final class SettingsForm
{
    /**
     * @param  list<SettingField>  $fields
     * @param  array<string, mixed>  $stored
     * @return list<Field>
     */
    public static function components(array $fields, array $stored): array
    {
        $settings = app(PluginSettings::class);
        $components = [];

        foreach ($fields as $field) {
            $saved = $field->secret && $settings->hasSecret($stored, $field->key);
            $help = $field->help();

            if ($field->secret) {
                $note = $saved ? __('plugins.panel.secret_saved') : __('plugins.panel.secret_new');
                $help = trim(($help ?? '').' '.$note);
            }

            $components[] = self::input($field, $saved)
                ->label($field->label())
                ->helperText($help);

            // A required secret can only be replaced, so the plugin never loses it by accident.
            if ($saved && ! $field->required) {
                $components[] = Checkbox::make(PluginSettings::CLEAR_PREFIX.$field->key)
                    ->label(__('plugins.panel.clear_secret', ['field' => $field->label()]));
            }
        }

        return $components;
    }

    /**
     * Saves through $save and says how it went. When the plugin refuses the values, the form stays open with its reasons.
     */
    public static function save(Closure $save, Action $action): void
    {
        try {
            $save();
        } catch (SettingsRejected $e) {
            Notification::make()
                ->danger()
                ->title(__('plugins.errors.settings_rejected'))
                ->body(implode('<br>', array_map(fn (string $reason): string => e($reason), $e->reasons)))
                ->send();

            $action->halt();

            return;
        } catch (PackageException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }

        Notification::make()->success()->title(__('plugins.notifications.settings_saved'))->send();
    }

    private static function input(SettingField $field, bool $saved): Field
    {
        $placeholder = $field->placeholder();

        // Keys, tokens, and addresses read left to right, also in the Arabic interface.
        $leftToRight = ['dir' => 'ltr'];

        return match ($field->type) {
            'bool' => Toggle::make($field->key),
            'number' => TextInput::make($field->key)->numeric()->required($field->required)->placeholder($placeholder),
            'textarea' => Textarea::make($field->key)->rows(4)->required($field->required)->placeholder($placeholder),
            'select' => Select::make($field->key)->options($field->options())->required($field->required)->placeholder($placeholder),
            'url' => TextInput::make($field->key)->url()->required($field->required)->placeholder($placeholder)->extraInputAttributes($leftToRight),
            default => $field->secret
                ? TextInput::make($field->key)
                    ->password()
                    ->revealable()
                    ->autocomplete('new-password')
                    ->required($field->required && ! $saved)
                    ->placeholder($placeholder)
                    ->extraInputAttributes($leftToRight)
                : TextInput::make($field->key)->required($field->required)->placeholder($placeholder),
        };
    }
}
