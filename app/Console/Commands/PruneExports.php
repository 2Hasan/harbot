<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exports\Exporter;
use App\Models\Export;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes export files, and their records, once they are more than 24 hours old (§9). The scheduler runs it hourly.
 */
class PruneExports extends Command
{
    protected $signature = 'exports:prune';

    protected $description = 'Delete export files, and their records, once they are more than 24 hours old.';

    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $deleted = 0;

        Export::query()
            ->where(function ($query) use ($now): void {
                $query->where('expires_at', '<=', $now)
                    ->orWhere(fn ($failed) => $failed->whereNull('expires_at')->where('created_at', '<=', $now->subDay()));
            })
            ->get()
            ->each(function (Export $export) use (&$deleted): void {
                if ($export->file_path !== null && Storage::disk(Exporter::DISK)->exists($export->file_path)) {
                    Storage::disk(Exporter::DISK)->delete($export->file_path);
                }

                $export->delete();
                $deleted++;
            });

        $this->info("Deleted {$deleted} expired export(s).");

        return self::SUCCESS;
    }
}
