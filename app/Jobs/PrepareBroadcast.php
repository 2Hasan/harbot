<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Broadcasts\Audience;
use App\Broadcasts\BroadcastService;
use App\Enums\BroadcastStatus;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Copies the audience of a starting broadcast into its recipients, then queues one send for each (§7).
 */
class PrepareBroadcast implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(public int $broadcastId)
    {
        $this->onQueue('broadcasts');
    }

    public function handle(Audience $audience, BroadcastService $service): void
    {
        $broadcast = Broadcast::query()->find($this->broadcastId);

        if ($broadcast === null || $broadcast->status !== BroadcastStatus::Sending) {
            return;
        }

        // The recipients are copied once. A rerun finds them already there and only queues the sends.
        if (! BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->exists()) {
            $broadcast->update(['total' => $audience->freeze($broadcast)]);
        }

        $service->dispatchPending($broadcast);
        $service->settle($broadcast->id);
    }
}
