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
use Illuminate\Support\Facades\DB;

/**
 * Copies the audience of a starting broadcast into its recipients, then queues one send for each (§7).
 *
 * It is safe to run again: the recipients are copied once, and a recipient is claimed before it is sent to.
 */
class PrepareBroadcast implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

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

        // The row is locked, so two runs never copy the audience twice, and the total is saved together with the recipients.
        DB::transaction(function () use ($audience): void {
            $locked = Broadcast::query()->lockForUpdate()->findOrFail($this->broadcastId);

            if (! BroadcastRecipient::query()->where('broadcast_id', $locked->id)->exists()) {
                $locked->update(['total' => $audience->freeze($locked)]);
            }
        });

        $service->dispatchPending($broadcast);
        $service->settle($broadcast->id);
    }
}
