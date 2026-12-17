<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="space-y-4 rounded-md border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-gray-900" aria-labelledby="settings-account">
            <h2 id="settings-account" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('settings.account.heading') }}</h2>

            <dl class="space-y-3 text-sm">
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('settings.account.name') }}</dt>
                    <dd class="font-medium text-gray-950 dark:text-white">{{ $user->name }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('settings.account.email') }}</dt>
                    <dd class="font-medium text-gray-950 dark:text-white"><bdi>{{ $user->email }}</bdi></dd>
                </div>
            </dl>
        </section>

        <section class="space-y-4 rounded-md border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-gray-900" aria-labelledby="settings-two-factor">
            <h2 id="settings-two-factor" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('settings.two_factor.heading') }}</h2>

            <p class="text-sm text-gray-700 dark:text-gray-200">
                {{ $twoFactor ? __('settings.two_factor.on') : __('settings.two_factor.off') }}
            </p>

            @if ($profileUrl !== null)
                <a
                    href="{{ $profileUrl }}"
                    class="inline-flex items-center rounded-[3px] border border-gray-300 px-3 py-2 text-sm font-medium text-gray-950 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 dark:border-white/20 dark:text-white dark:hover:bg-white/5"
                >{{ __('settings.two_factor.manage') }}</a>
            @endif
        </section>

        <section class="space-y-4 rounded-md border border-gray-200 bg-white p-5 lg:col-span-2 dark:border-white/10 dark:bg-gray-900" aria-labelledby="settings-general">
            <h2 id="settings-general" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('settings.general.heading') }}</h2>

            <dl class="grid gap-5 text-sm sm:grid-cols-2">
                <div class="space-y-1">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('settings.general.language') }}</dt>
                    <dd class="font-medium text-gray-950 dark:text-white"><bdi>{{ $language }}</bdi></dd>
                </div>

                <div class="space-y-1">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('settings.general.owner') }}</dt>
                    <dd class="font-medium tabular-nums text-gray-950 dark:text-white"><bdi>{{ $ownerTelegramId ?? __('settings.not_set') }}</bdi></dd>
                </div>

                <div class="space-y-1">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('settings.general.time_zone') }}</dt>
                    <dd class="font-medium text-gray-950 dark:text-white"><bdi>{{ $defaultTimeZone }}</bdi></dd>
                </div>

                <div class="space-y-1">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('settings.general.unknown_reply') }}</dt>
                    <dd class="whitespace-pre-line text-gray-950 dark:text-white">{{ $unknownCommandReply ?? __('settings.general.built_in') }}</dd>
                </div>
            </dl>
        </section>

        <section class="space-y-3 rounded-md border border-gray-200 bg-white p-5 lg:col-span-2 dark:border-white/10 dark:bg-gray-900" aria-labelledby="settings-links">
            <h2 id="settings-links" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('settings.links.heading') }}</h2>

            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                <li class="flex items-center justify-between gap-4 py-3 text-sm">
                    <div class="space-y-0.5">
                        <p class="font-medium text-gray-950 dark:text-white">{{ __('operations.panel.alerts_nav') }}</p>
                        <p class="text-gray-600 dark:text-gray-300">
                            {{ __('settings.links.alerts_summary', ['bot' => $alertsBot?->name ?? __('settings.not_set'), 'on' => $alertKindsOn, 'total' => $alertKindsTotal]) }}
                        </p>
                    </div>
                    <a href="{{ $alertsUrl }}" class="shrink-0 font-medium text-primary-600 hover:underline dark:text-primary-400">{{ __('settings.links.manage') }}</a>
                </li>

                <li class="flex items-center justify-between gap-4 py-3 text-sm">
                    <div class="space-y-0.5">
                        <p class="font-medium text-gray-950 dark:text-white">{{ __('users.retention.navigation') }}</p>
                        <p class="text-gray-600 dark:text-gray-300">{{ __('settings.links.retention_summary', ['days' => $retentionDays]) }}</p>
                    </div>
                    <a href="{{ $retentionUrl }}" class="shrink-0 font-medium text-primary-600 hover:underline dark:text-primary-400">{{ __('settings.links.manage') }}</a>
                </li>
            </ul>
        </section>
    </div>
</x-filament-panels::page>
