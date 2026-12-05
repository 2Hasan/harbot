<x-filament-panels::page>
    <div class="space-y-6">
        <section class="flex flex-col gap-3 rounded-md border border-gray-200 bg-white p-5 sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-gray-900">
            <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('operations.panel.backups_help') }}</p>
            <button
                type="button"
                wire:click="backUpNow"
                class="inline-flex shrink-0 items-center rounded-[3px] bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-500"
            >{{ __('operations.panel.back_up_now') }}</button>
        </section>

        <section class="overflow-hidden rounded-md border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
            <table class="w-full text-start text-sm">
                <thead class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                    <tr>
                        <th class="px-4 py-3 text-start font-medium">{{ __('operations.panel.backup_name') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('operations.panel.backup_size') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('operations.panel.backup_date') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @forelse ($backups as $backup)
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs">{{ $backup['name'] }}</td>
                            <td class="px-4 py-3">{{ number_format($backup['size'] / 1048576, 1) }} MB</td>
                            <td class="px-4 py-3">{{ \Illuminate\Support\Carbon::createFromTimestamp($backup['date'])->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</td>
                            <td class="px-4 py-3 text-end">
                                <button
                                    type="button"
                                    wire:click="download('{{ $backup['path'] }}')"
                                    class="font-medium text-primary-600 hover:underline dark:text-primary-400"
                                >{{ __('operations.panel.download') }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-8 text-center text-gray-500">{{ __('operations.panel.no_backups') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
</x-filament-panels::page>
