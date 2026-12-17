<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Pages;

use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Simulator\Simulator;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The bot simulator (§9): a chat with the bot, without Telegram. Each turn runs through the real pipeline, and nothing is saved.
 */
class BotSimulator extends Page
{
    use InteractsWithRecord;

    protected static string $resource = BotResource::class;

    protected string $view = 'filament.resources.bots.pages.bot-simulator';

    /** @var list<array<string, mixed>> The turns of this session, oldest first. Kept in the page, not in the database. */
    public array $transcript = [];

    public string $message = '';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string|Htmlable
    {
        return __('simulator.title');
    }

    /**
     * @return array<string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            BotResource::getUrl('view', ['record' => $this->bot()]) => $this->bot()->name,
            __('simulator.open'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return ['mark' => $this->bot()->photoUrl()];
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('simulator.help');
    }

    public function send(): void
    {
        $text = trim($this->message);

        $this->message = '';

        if ($text === '') {
            return;
        }

        $this->transcript[] = app(Simulator::class)->send($this->bot(), $text)->toArray();
    }

    public function press(string $data, int $messageId): void
    {
        $this->transcript[] = app(Simulator::class)->press($this->bot(), $data, $messageId)->toArray();
    }

    public function clear(): void
    {
        $this->transcript = [];
    }

    private function bot(): Bot
    {
        $record = $this->getRecord();
        assert($record instanceof Bot);

        return $record;
    }
}
