<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exports\Exporter;
use App\Models\Export;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Writes one export's file, on the "exports" queue (§9). A failure is kept on the export, so the panel can say what went wrong.
 */
class GenerateExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $exportId)
    {
        $this->onQueue('exports');
    }

    public function handle(Exporter $exporter): void
    {
        $export = Export::query()->find($this->exportId);

        if ($export === null || $export->status !== Export::QUEUED) {
            return;
        }

        try {
            $exporter->build($export);
        } catch (Throwable $e) {
            $export->update([
                'status' => Export::FAILED,
                'error' => mb_substr($e->getMessage(), 0, 500),
            ]);
        }
    }
}
