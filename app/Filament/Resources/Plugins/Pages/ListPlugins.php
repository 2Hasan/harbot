<?php

declare(strict_types=1);

namespace App\Filament\Resources\Plugins\Pages;

use App\Filament\Resources\Plugins\PluginResource;
use App\Filament\Support\HidesBreadcrumbs;
use App\Models\Bot;
use App\Models\Plugin;
use App\Plugins\PackageException;
use App\Plugins\PluginAssignments;
use App\Plugins\PluginInstaller;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\On;

class ListPlugins extends ListRecords
{
    use HidesBreadcrumbs;

    protected static string $resource = PluginResource::class;

    /**
     * Uploading a package installs it, or updates the installed plugin when the slug is already installed (§4).
     * After a new install, the owner is asked whether to enable the plugin on the bots that already exist (§4).
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label(__('plugins.panel.upload'))
                ->modalSubmitActionLabel(__('plugins.panel.upload'))
                ->schema([
                    FileUpload::make('package')
                        ->label(__('plugins.panel.package'))
                        ->disk('local')
                        ->directory('plugin-uploads')
                        ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])
                        ->maxSize(config()->integer('plugins.max_upload_kilobytes', 5120))
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $relative = is_string($data['package'] ?? null) ? $data['package'] : '';
                    $path = Storage::disk('local')->path($relative);

                    try {
                        $installer = app(PluginInstaller::class);
                        $isUpdate = false;

                        try {
                            $plugin = $installer->install($path);
                            $message = __('plugins.notifications.installed', ['name' => $plugin->name, 'version' => $plugin->version]);
                        } catch (PackageException $e) {
                            if ($e->key !== 'already_installed') {
                                throw $e;
                            }

                            $plugin = $installer->update($path);
                            $isUpdate = true;
                            $message = __('plugins.notifications.updated', ['name' => $plugin->name, 'version' => $plugin->version]);
                        }

                        $notification = Notification::make()
                            ->success()
                            ->title(is_string($message) ? $message : '');

                        if (! $isUpdate && Bot::query()->exists()) {
                            $notification
                                ->body(__('plugins.panel.enable_all_question'))
                                ->actions([
                                    Action::make('enable_all')
                                        ->label(__('plugins.panel.enable_all'))
                                        ->button()
                                        // A notification is sent to the browser as data, so a closure here would be dropped.
                                        ->dispatch('enable-plugin-everywhere', ['plugin' => $plugin->id])
                                        ->close(),
                                ])
                                ->persistent();
                        }

                        $notification->send();
                    } catch (PackageException $e) {
                        Notification::make()->danger()->title($e->getMessage())->persistent()->send();
                    } finally {
                        Storage::disk('local')->delete($relative);
                    }
                }),
        ];
    }

    /**
     * The answer to "enable it for all current bots?" after an upload (§4).
     */
    #[On('enable-plugin-everywhere')]
    public function enableEverywhere(int $plugin): void
    {
        $installed = Plugin::query()->where('status', 'installed')->find($plugin);

        if ($installed === null) {
            return;
        }

        $result = app(PluginAssignments::class)->enableForAll($installed);

        Notification::make()
            ->success()
            ->title(__('plugins.notifications.enabled_for_all', [
                'enabled' => (string) $result['enabled'],
                'skipped' => (string) $result['skipped'],
            ]))
            ->send();
    }
}
