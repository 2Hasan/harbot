<x-filament-panels::page>
    @if ($bot === null || $owner === null)
        <p class="rounded-md border border-warning-600/40 bg-warning-50 p-4 text-sm text-warning-800 dark:border-warning-400/40 dark:bg-warning-400/10 dark:text-warning-200">
            {{ __('operations.panel.alerts_incomplete') }}
        </p>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <section class="overflow-hidden lg:col-span-2 rounded-md border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900" aria-labelledby="alert-types">
            <h2 id="alert-types" class="border-b border-gray-200 px-5 py-4 text-base font-semibold text-gray-950 dark:border-white/10 dark:text-white">{{ __('operations.panel.alerts_types') }}</h2>

            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach (\App\Enums\AlertType::cases() as $type)
                    <li class="flex items-center justify-between gap-4 px-5 py-3 text-sm">
                        <span class="font-medium text-gray-950 dark:text-white">{{ $type->label() }}</span>
                        <span class="flex shrink-0 items-center gap-2 text-gray-700 dark:text-gray-200">
                            <span class="size-2.5 rounded-[2px] {{ $types[$type->value] ? 'bg-success-600 dark:bg-success-400' : 'bg-gray-400 dark:bg-gray-500' }}" aria-hidden="true"></span>
                            {{ $types[$type->value] ? __('operations.panel.state_on') : __('operations.panel.state_off') }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="space-y-5 p-5 rounded-md border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900" aria-labelledby="alert-channel">
            <h2 id="alert-channel" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('operations.panel.alerts_channel') }}</h2>

            <dl class="space-y-4 text-sm">
                <div class="space-y-1">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('operations.panel.alerts_bot') }}</dt>
                    <dd class="flex items-center gap-2 font-medium text-gray-950 dark:text-white">
                        @if ($bot !== null)
                            <img src="{{ $bot->photoUrl() }}" alt="" class="size-6 rounded-[3px]">
                            {{ $bot->name }}
                        @else
                            {{ __('operations.panel.not_set') }}
                        @endif
                    </dd>
                </div>

                <div class="space-y-1">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('settings.general.owner') }}</dt>
                    <dd class="font-medium tabular-nums text-gray-950 dark:text-white"><bdi>{{ $owner ?? __('operations.panel.not_set') }}</bdi></dd>
                </div>
            </dl>

            <a href="{{ $settingsUrl }}" class="inline-block text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">{{ __('operations.panel.alerts_owner_link') }}</a>
        </section>
    </div>
</x-filament-panels::page>
