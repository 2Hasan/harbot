<?php

namespace App\Filament\Resources\Plugins\Pages;

use App\Filament\Resources\Plugins\PluginResource;
use App\Plugins\PackageException;
use App\Plugins\PluginInstaller;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;

class ListPlugins extends ListRecords
{
    protected static string $resource = PluginResource::class;

    /**
     * Uploading a package installs it, or updates the installed plugin when the slug is already installed (§4).
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label(__('plugins.panel.upload'))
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

                        try {
                            $plugin = $installer->install($path);
                            $message = __('plugins.notifications.installed', ['name' => $plugin->name, 'version' => $plugin->version]);
                        } catch (PackageException $e) {
                            if ($e->key !== 'already_installed') {
                                throw $e;
                            }

                            $plugin = $installer->update($path);
                            $message = __('plugins.notifications.updated', ['name' => $plugin->name, 'version' => $plugin->version]);
                        }

                        Notification::make()->success()->title(is_string($message) ? $message : '')->send();
                    } catch (PackageException $e) {
                        Notification::make()->danger()->title($e->getMessage())->persistent()->send();
                    } finally {
                        Storage::disk('local')->delete($relative);
                    }
                }),
        ];
    }
}
