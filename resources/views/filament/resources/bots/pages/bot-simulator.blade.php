<x-filament-panels::page>
    <div class="space-y-6">
        <section class="space-y-5 rounded-md border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-gray-900">
            @forelse ($transcript as $turn)
                <div class="space-y-3">
                    {{-- The tester's message, on the start side. --}}
                    <div class="flex justify-start">
                        <p class="max-w-[75%] whitespace-pre-wrap rounded-2xl bg-gray-100 px-4 py-2 text-sm text-gray-950 dark:bg-white/10 dark:text-white">{{ $turn['incoming'] }}</p>
                    </div>

                    {{-- The bot's replies, on the other side. --}}
                    @foreach ($turn['replies'] as $reply)
                        <div class="flex items-end justify-end gap-2">
                            <div class="max-w-[75%] space-y-2 rounded-2xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-gray-800">
                                @if ($reply['photo'])
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('simulator.photo') }}</p>
                                @endif

                                @if ($reply['text'] !== '')
                                    <p class="whitespace-pre-wrap text-sm text-gray-950 dark:text-white">{{ $reply['text'] }}</p>
                                @endif

                                @if ($reply['buttons'] !== [])
                                    <div class="space-y-1 pt-1">
                                        @foreach ($reply['buttons'] as $button)
                                            @if ($button['data'] !== null)
                                                <button
                                                    type="button"
                                                    wire:click="press(@js($button['data']), {{ (int) $reply['message_id'] }})"
                                                    class="block w-full rounded-[3px] border border-gray-200 px-3 py-1.5 text-sm text-gray-950 hover:bg-gray-50 dark:border-white/10 dark:text-white dark:hover:bg-white/5"
                                                >{{ $button['text'] }}</button>
                                            @elseif ($button['url'] !== null)
                                                <a
                                                    href="{{ $button['url'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="block w-full rounded-[3px] border border-gray-200 px-3 py-1.5 text-center text-sm text-primary-600 hover:bg-gray-50 dark:border-white/10 dark:hover:bg-white/5"
                                                >{{ $button['text'] }}</a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <img src="{{ $mark }}" alt="" class="size-7 shrink-0 rounded-[3px]">
                        </div>
                    @endforeach

                    @foreach ($turn['notices'] as $notice)
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $notice }}</p>
                    @endforeach

                    {{-- How the turn was handled, how long it took, and what went wrong. --}}
                    <div class="space-y-1 text-xs text-gray-500 dark:text-gray-400">
                        <p>{{ $turn['plugin'] !== null ? __('simulator.handled_by', ['plugin' => $turn['plugin']]) : __('simulator.not_handled') }}</p>
                        <p>{{ __('simulator.duration', ['ms' => $turn['durationMs']]) }}</p>
                        @if ($turn['note'] !== null)
                            <p>{{ __('simulator.skipped', ['note' => __('insight.notes.'.$turn['note'])]) }}</p>
                        @endif
                    </div>

                    @if ($turn['error'] !== null)
                        <div class="space-y-2 rounded-md border border-danger-600 p-3">
                            <p class="text-sm font-medium text-danger-600">{{ __('simulator.error_title') }}</p>
                            <p class="text-sm text-gray-950 dark:text-white">{{ $turn['error']['class'] }}: {{ $turn['error']['message'] }}</p>
                            <pre class="max-h-64 overflow-auto whitespace-pre-wrap font-mono text-xs text-gray-600 dark:text-gray-300">{{ $turn['error']['trace'] }}</pre>
                        </div>
                    @endif
                </div>
            @empty
                <p class="py-12 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('simulator.empty') }}</p>
            @endforelse
        </section>

        <form wire:submit="send" class="flex flex-col gap-3 sm:flex-row">
            <input
                type="text"
                wire:model="message"
                aria-label="{{ __('simulator.placeholder') }}"
                placeholder="{{ __('simulator.placeholder') }}"
                autocomplete="off"
                autofocus
                class="block w-full rounded-[3px] border border-gray-300 bg-white px-3 py-2 text-sm text-gray-950 placeholder:text-gray-500 focus-visible:outline-2 focus-visible:outline-primary-600 dark:border-white/10 dark:bg-gray-900 dark:text-white dark:placeholder:text-gray-400"
            >
            <x-filament::button type="submit">{{ __('simulator.send') }}</x-filament::button>
            <x-filament::button type="button" color="gray" wire:click="clear">{{ __('simulator.clear') }}</x-filament::button>
        </form>
    </div>
</x-filament-panels::page>
