<x-filament-panels::page>
    <section class="overflow-x-auto rounded-md border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
        @if ($backups === [])
            <p class="px-5 py-12 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('operations.panel.no_backups') }}</p>
        @else
            <table class="w-full text-start text-sm">
                <thead class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                    <tr>
                        <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('operations.panel.backup_date') }}</th>
                        <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('operations.panel.backup_size') }}</th>
                        <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('operations.panel.backup_name') }}</th>
                        <th scope="col" class="px-5 py-3"><span class="sr-only">{{ __('operations.panel.download') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 text-gray-950 dark:divide-white/10 dark:text-white">
                    @foreach ($backups as $backup)
                        <tr>
                            <td class="px-5 py-3 whitespace-nowrap tabular-nums">{{ \Illuminate\Support\Carbon::createFromTimestamp($backup['date'])->timezone(config()->string('platform.stats.time_zone', 'UTC'))->locale(app()->getLocale())->translatedFormat('j M Y H:i') }}</td>
                            <td class="px-5 py-3 whitespace-nowrap tabular-nums"><bdi>{{ \Illuminate\Support\Number::fileSize($backup['size'], maxPrecision: 1) }}</bdi></td>
                            <td class="px-5 py-3 font-mono text-xs text-gray-600 dark:text-gray-300"><bdi>{{ $backup['name'] }}</bdi></td>
                            <td class="px-5 py-3 text-end">
                                <button
                                    type="button"
                                    wire:click="download(@js($backup['path']))"
                                    class="font-medium text-primary-600 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 dark:text-primary-400"
                                >{{ __('operations.panel.download') }}</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-filament-panels::page>
