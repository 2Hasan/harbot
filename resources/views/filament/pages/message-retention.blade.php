<x-filament-panels::page>
    <section class="p-5 rounded-md border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
        <dl class="grid gap-6 text-sm sm:grid-cols-3">
            <div class="space-y-1">
                <dt class="text-gray-500 dark:text-gray-400">{{ __('users.retention.period') }}</dt>
                <dd class="text-base font-semibold tabular-nums text-gray-950 dark:text-white">{{ __('users.retention.period_value', ['days' => $days]) }}</dd>
            </div>
            <div class="space-y-1">
                <dt class="text-gray-500 dark:text-gray-400">{{ __('users.retention.stored') }}</dt>
                <dd class="text-base font-semibold tabular-nums text-gray-950 dark:text-white">{{ number_format($stored) }}</dd>
            </div>
            <div class="space-y-1">
                <dt class="text-gray-500 dark:text-gray-400">{{ __('users.retention.oldest') }}</dt>
                <dd class="text-base font-semibold tabular-nums text-gray-950 dark:text-white">{{ $oldest ?? __('users.retention.none') }}</dd>
            </div>
        </dl>
    </section>
</x-filament-panels::page>
