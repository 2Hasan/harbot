<?php

declare(strict_types=1);

namespace App\Simulator;

/**
 * What one simulated turn produced (§9): the input, the replies the bot sent, which plugin handled it, how long it took,
 * and any error with its stack trace.
 */
final readonly class SimulatedTurn
{
    /**
     * @param  list<array{message_id: int, text: string, photo: bool, edited: bool, buttons: list<array{text: string, data: ?string, url: ?string}>}>  $replies
     * @param  list<string>  $notices  The texts of the answers to button presses.
     * @param  ?array{class: string, message: string, trace: string}  $error
     */
    public function __construct(
        public string $incoming,
        public array $replies,
        public array $notices,
        public ?string $plugin,
        public string $result,
        public ?string $note,
        public int $durationMs,
        public ?array $error,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
