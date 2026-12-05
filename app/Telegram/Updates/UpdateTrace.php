<?php

declare(strict_types=1);

namespace App\Telegram\Updates;

use App\Enums\UpdateResult;
use Throwable;

/**
 * What happened to the update that is being processed right now (§8). The pipeline, the built-in handlers, and the plugin
 * calls each record their part here, and the job writes the result to the update log once the update is done.
 *
 * One instance serves the whole worker, so every update starts with reset().
 */
final class UpdateTrace
{
    public ?string $plugin = null;

    public UpdateResult $result = UpdateResult::Unhandled;

    public ?string $note = null;

    public ?Throwable $error = null;

    public function reset(): void
    {
        $this->plugin = null;
        $this->result = UpdateResult::Unhandled;
        $this->note = null;
        $this->error = null;
    }

    /**
     * A handler took the update and returned. A failure recorded earlier keeps its place.
     */
    public function handledBy(string $plugin): void
    {
        if ($this->result === UpdateResult::Failed) {
            return;
        }

        $this->plugin = $plugin;
        $this->result = UpdateResult::Handled;
    }

    /**
     * A handler threw. The plugin is named when the failure came from one.
     */
    public function failedIn(?string $plugin, Throwable $e): void
    {
        $this->plugin ??= $plugin;
        $this->result = UpdateResult::Failed;
        $this->error = $e;
    }

    /**
     * A pipeline stage stopped the update before any handler ran. The note says why, for example "banned".
     */
    public function skippedFor(string $note): void
    {
        $this->result = UpdateResult::Skipped;
        $this->note = $note;
    }
}
