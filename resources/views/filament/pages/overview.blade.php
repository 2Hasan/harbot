<x-filament-panels::page>
    <div class="grid gap-8 lg:grid-cols-5">
        <section class="space-y-3 lg:col-span-3" aria-labelledby="overview-attention">
            <h2 id="overview-attention" class="text-lg font-semibold text-gray-950 dark:text-white">
                {{ __('overview.attention.heading') }}
            </h2>

            @if ($summary['attention'] === [])
                <p class="rounded-md border border-gray-200 bg-white p-5 text-sm text-gray-600 dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
                    {{ __('overview.attention.empty') }}
                </p>
            @else
                <ul class="divide-y divide-gray-200 overflow-hidden rounded-md border border-gray-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-gray-900">
                    @foreach ($summary['attention'] as $item)
                        @php
                            $dot = match ($item->tone) {
                                'danger' => 'bg-danger-600',
                                'warning' => 'bg-warning-600',
                                default => 'bg-gray-500 dark:bg-gray-400',
                            };
                        @endphp

                        <li class="flex items-center justify-between gap-4 p-4">
                            <a
                                href="{{ $item->url }}"
                                class="font-medium text-gray-950 underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 dark:text-white"
                            >{{ $item->label }}</a>

                            <span class="flex shrink-0 items-center gap-2 text-sm text-gray-700 tabular-nums dark:text-gray-200">
                                <span class="size-2.5 rounded-[2px] {{ $dot }}" aria-hidden="true"></span>
                                <span>{{ __('overview.tones.'.$item->tone) }}</span>
                                <span class="font-semibold">{{ $item->count }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="space-y-3 lg:col-span-2" aria-labelledby="overview-activity">
            <h2 id="overview-activity" class="text-lg font-semibold text-gray-950 dark:text-white">
                {{ __('overview.activity.heading') }}
            </h2>

            <p class="text-sm text-gray-700 tabular-nums dark:text-gray-200">
                {{ __('overview.activity.summary', ['updates' => $summary['updates'], 'failed' => $summary['failed']]) }}
            </p>

            <h3 class="pt-2 text-sm font-medium text-gray-950 dark:text-white">
                {{ __('overview.activity.commands') }}
            </h3>

            @if ($summary['commands'] === [])
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('overview.activity.no_commands') }}</p>
            @else
                <ul class="divide-y divide-gray-200 overflow-hidden rounded-md border border-gray-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-gray-900">
                    @foreach ($summary['commands'] as $row)
                        <li class="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                            <span class="font-mono text-gray-950 dark:text-white" dir="ltr">{{ $row['command'] }}</span>
                            <span class="tabular-nums text-gray-700 dark:text-gray-200">{{ $row['executions'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section aria-label="{{ __('overview.activity.chart') }}">
        @livewire(\App\Filament\Charts\OverviewActivityChart::class)
    </section>
</x-filament-panels::page>
