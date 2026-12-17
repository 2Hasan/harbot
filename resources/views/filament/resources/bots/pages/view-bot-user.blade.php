<x-filament-panels::page>
    @php($messages = $this->history())
    @php($tags = app(\App\Conversations\UserModeration::class)->tagsOf($botUser))

    <div class="space-y-6">
        <section class="rounded-md border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-gray-900">
            <dl class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('users.panel.status') }}</dt>
                    <dd class="mt-1 text-sm font-medium">{{ $botUser->status->label() }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('users.panel.telegram_id') }}</dt>
                    <dd class="mt-1 font-mono text-sm">{{ $botUser->telegramUser?->telegram_id }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('users.panel.username') }}</dt>
                    <dd class="mt-1 text-sm">{{ \App\Telegram\Username::display($botUser->telegramUser?->username) ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('users.panel.messages') }}</dt>
                    <dd class="mt-1 text-sm">{{ $botUser->message_count }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('users.panel.first_seen') }}</dt>
                    <dd class="mt-1 text-sm">{{ $botUser->first_seen_at?->timezone($bot->time_zone)->format('Y-m-d H:i') ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('users.panel.last_seen') }}</dt>
                    <dd class="mt-1 text-sm">{{ $botUser->last_seen_at?->timezone($bot->time_zone)->format('Y-m-d H:i') ?? __('users.panel.never') }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('users.panel.tags') }}</dt>
                    <dd class="mt-1 flex flex-wrap gap-2">
                        @forelse ($tags as $tag)
                            <span class="rounded-[3px] border border-gray-300 px-2 py-0.5 text-xs dark:border-white/20">{{ $tag->name }}</span>
                        @empty
                            <span class="text-sm text-gray-400">—</span>
                        @endforelse
                    </dd>
                </div>
            </dl>
        </section>

        <section class="space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="text-base font-semibold">{{ __('users.panel.conversation') }}</h2>
                <input
                    type="search"
                    wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('users.panel.search_messages') }}"
                    aria-label="{{ __('users.panel.search_messages') }}"
                    class="w-full rounded-[3px] border border-gray-300 bg-white px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-primary-600 sm:w-72 dark:border-white/10 dark:bg-gray-900"
                />
            </div>

            @php($day = null)
            <div class="space-y-3">
                @forelse ($messages->getCollection()->reverse() as $message)
                    @php($outgoing = $message->direction === \App\Enums\MessageDirection::Out)
                    @php($sentAt = $message->created_at->timezone($bot->time_zone)->locale(app()->getLocale()))
                    @php($keyboard = is_array($message->payload['reply_markup']['inline_keyboard'] ?? null) ? $message->payload['reply_markup']['inline_keyboard'] : [])

                    {{-- The date once, above the first message of each day. --}}
                    @if ($day !== $sentAt->toDateString())
                        @php($day = $sentAt->toDateString())
                        <p class="pt-3 text-center text-xs font-medium text-gray-500 dark:text-gray-400">{{ $sentAt->translatedFormat('j M Y') }}</p>
                    @endif

                    <div class="flex items-end gap-2 {{ $outgoing ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-[85%] rounded-2xl px-4 py-2 text-sm text-gray-950 sm:max-w-[70%] dark:text-white {{ $outgoing ? 'border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-800' : 'bg-gray-200 dark:bg-white/10' }}">
                            @if ($message->type === \App\Enums\MessageType::Callback)
                                <p class="text-xs text-gray-600 dark:text-gray-300">{{ __('users.types.callback') }}</p>
                            @elseif ($message->type->isMedia())
                                <p class="text-xs text-gray-600 dark:text-gray-300">{{ $message->type->label() }}</p>
                            @endif

                            @if ($message->text !== null && $message->text !== '')
                                <p dir="auto" class="break-words whitespace-pre-line">{{ $message->text }}</p>
                            @endif

                            {{-- The buttons the message carried, in the rows Telegram showed. --}}
                            @foreach ($keyboard as $row)
                                <div class="mt-2 flex gap-1">
                                    @foreach (is_array($row) ? $row : [] as $button)
                                        <span class="flex-1 rounded-[3px] border border-gray-300 px-3 py-1 text-center text-xs dark:border-white/20">{{ is_array($button) && is_string($button['text'] ?? null) ? $button['text'] : '' }}</span>
                                    @endforeach
                                </div>
                            @endforeach

                            <p class="mt-1 flex flex-wrap gap-x-2 text-xs text-gray-600 dark:text-gray-400">
                                <span class="tabular-nums">{{ $sentAt->format('H:i') }}</span>
                                @if ($outgoing && $message->source)
                                    <span>{{ $message->source->label() }}</span>
                                @endif
                                @if ($message->chat && $message->chat->type !== 'private')
                                    <span>{{ __('users.panel.group') }}: {{ $message->chat->title }}</span>
                                @endif
                                @if ($message->is_edited)
                                    <span>{{ __('users.panel.edited') }}</span>
                                @endif
                            </p>
                        </div>

                        @if ($outgoing)
                            <img src="{{ $bot->photoUrl() }}" alt="" class="size-7 shrink-0 rounded-[3px]">
                        @endif
                    </div>
                @empty
                    <p class="py-12 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('users.panel.no_messages') }}</p>
                @endforelse
            </div>

            <div>{{ $messages->links() }}</div>
        </section>
    </div>
</x-filament-panels::page>
