<x-filament-panels::page>
    @if ($result === null)
        <section class="rounded-md border border-gray-200 bg-white p-5 text-sm text-gray-600 dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
            {{ __('insight.health.never') }}
        </section>
    @else
        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ __('insight.health.checked_at', ['time' => $result['checked_at']->timezone(config()->string('platform.stats.time_zone', 'UTC'))->locale(app()->getLocale())->translatedFormat('j M Y H:i')]) }}
        </p>

        <section class="overflow-hidden rounded-md border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($result['checks'] as $check)
                    @php
                        $dot = match ($check->status) {
                            \App\Enums\HealthStatus::Ok => 'bg-success-600',
                            \App\Enums\HealthStatus::Warning => 'bg-warning-600',
                            default => 'bg-danger-600',
                        };
                    @endphp

                    <li class="flex flex-col gap-2 p-4 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-950 dark:text-white">{{ $check->label }}</p>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $check->detail }}</p>
                        </div>

                        <p class="flex shrink-0 items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <span class="size-2.5 rounded-[2px] {{ $dot }}"></span>
                            {{ $check->status->label() }}
                        </p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-filament-panels::page>
