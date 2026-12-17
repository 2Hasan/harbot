<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Audit\AuditLogger;
use App\Conversations\MessageRetention;
use App\Models\User;
use App\Operations\OperatorSettings;
use App\Settings\GeneralSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

/**
 * The owner's settings (§12, Settings): the account and its password, two-factor sign-in, the owner's Telegram id, the time zone a new
 * bot starts with, and the reply to an unknown command. Alerts and message retention keep their own pages, summarized here with a link.
 */
class SettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.pages.settings';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.system');
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('settings.navigation');
    }

    public function getTitle(): string|Htmlable
    {
        return __('settings.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $operator = app(OperatorSettings::class);
        $general = app(GeneralSettings::class);
        $alertTypes = $operator->alertTypes();

        return [
            'user' => $this->owner(),
            'twoFactor' => $this->owner()->getAppAuthenticationSecret() !== null,
            'profileUrl' => Filament::getProfileUrl(),
            'language' => __('settings.general.languages.'.$general->locale()),
            'ownerTelegramId' => $operator->ownerTelegramId(),
            'defaultTimeZone' => $general->defaultTimeZone(),
            'unknownCommandReply' => $general->unknownCommandReply(),
            'alertsBot' => $operator->alertsBot(),
            'alertKindsOn' => count(array_filter($alertTypes)),
            'alertKindsTotal' => count($alertTypes),
            'retentionDays' => app(MessageRetention::class)->days(),
            'alertsUrl' => AlertSettingsPage::getUrl(),
            'retentionUrl' => MessageRetentionPage::getUrl(),
        ];
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('general')
                ->label(__('settings.general.edit'))
                ->color('primary')
                ->fillForm(fn (): array => [
                    'owner_telegram_id' => app(OperatorSettings::class)->ownerTelegramId(),
                    'default_time_zone' => app(GeneralSettings::class)->defaultTimeZone(),
                    'unknown_command_reply' => app(GeneralSettings::class)->unknownCommandReply(),
                    'locale' => app(GeneralSettings::class)->locale(),
                ])
                ->schema($this->generalSchema())
                ->action(function (array $data): void {
                    $operator = app(OperatorSettings::class);
                    $general = app(GeneralSettings::class);

                    $operator->setOwnerTelegramId(is_numeric($data['owner_telegram_id'] ?? null) ? (int) $data['owner_telegram_id'] : null);

                    if (is_string($data['default_time_zone'] ?? null)) {
                        $general->setDefaultTimeZone($data['default_time_zone']);
                    }

                    if (is_string($data['locale'] ?? null)) {
                        $general->setLocale($data['locale']);
                    }

                    $general->setUnknownCommandReply(is_string($data['unknown_command_reply'] ?? null) ? $data['unknown_command_reply'] : null);

                    Notification::make()->success()->title(__('settings.saved'))->send();
                }),

            Action::make('account')
                ->label(__('settings.account.edit'))
                ->color('gray')
                ->fillForm(fn (): array => [
                    'name' => $this->owner()->name,
                    'email' => $this->owner()->email,
                ])
                ->schema([
                    TextInput::make('name')
                        ->label(__('settings.account.name'))
                        ->required()
                        ->maxLength(255),

                    TextInput::make('email')
                        ->label(__('settings.account.email'))
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(table: User::class, ignorable: $this->owner()),
                ])
                ->action(function (array $data): void {
                    $user = $this->owner();

                    $user->fill([
                        'name' => is_string($data['name'] ?? null) ? $data['name'] : $user->name,
                        'email' => is_string($data['email'] ?? null) ? $data['email'] : $user->email,
                    ]);

                    $changed = array_keys($user->getDirty());
                    $user->save();

                    if ($changed !== []) {
                        app(AuditLogger::class)->record('account.updated', $user, ['fields' => $changed]);
                    }

                    Notification::make()->success()->title(__('settings.account.saved'))->send();
                }),

            Action::make('password')
                ->label(__('settings.password.change'))
                ->color('gray')
                ->schema([
                    TextInput::make('current_password')
                        ->label(__('settings.password.current'))
                        ->password()
                        ->revealable()
                        ->currentPassword()
                        ->required(),

                    TextInput::make('password')
                        ->label(__('settings.password.new'))
                        ->helperText(__('settings.password.help'))
                        ->password()
                        ->revealable()
                        ->required()
                        ->minLength(12)
                        ->confirmed(),

                    TextInput::make('password_confirmation')
                        ->label(__('settings.password.confirm'))
                        ->password()
                        ->revealable()
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $user = $this->owner();
                    $password = is_string($data['password'] ?? null) ? $data['password'] : '';

                    $user->update(['password' => $password]);

                    // Keeps this session signed in and signs the other sessions out, since they still hold the old password.
                    Auth::logoutOtherDevices($password);

                    app(AuditLogger::class)->record('account.password_changed', $user);

                    Notification::make()->success()->title(__('settings.password.changed'))->send();
                }),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private function generalSchema(): array
    {
        $zones = timezone_identifiers_list();
        $languages = array_combine(GeneralSettings::LOCALES, array_map(
            fn (string $locale): string => __('settings.general.languages.'.$locale),
            GeneralSettings::LOCALES,
        ));

        return [
            Select::make('locale')
                ->label(__('settings.general.language'))
                ->helperText(__('settings.general.language_help'))
                ->options($languages),

            TextInput::make('owner_telegram_id')
                ->label(__('settings.general.owner'))
                ->helperText(__('settings.general.owner_help'))
                ->numeric()
                ->integer()
                ->minValue(1),

            Select::make('default_time_zone')
                ->label(__('settings.general.time_zone'))
                ->helperText(__('settings.general.time_zone_help'))
                ->options(array_combine($zones, $zones))
                ->searchable()
                ->required(),

            Textarea::make('unknown_command_reply')
                ->label(__('settings.general.unknown_reply'))
                ->helperText(__('settings.general.unknown_reply_help'))
                ->rows(3)
                ->maxLength(GeneralSettings::MAX_REPLY_LENGTH),
        ];
    }

    /**
     * The signed-in owner. The panel sits behind the login, so there is always one.
     */
    private function owner(): User
    {
        $user = Auth::user();

        assert($user instanceof User);

        return $user;
    }
}
