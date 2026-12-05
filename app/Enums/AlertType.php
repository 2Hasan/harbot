<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kinds of alert the owner can receive (§6). Each one can be switched on or off in the panel.
 */
enum AlertType: string
{
    case PluginFailure = 'plugin_failure';
    case Webhook = 'webhook';
    case FailedJob = 'failed_job';
    case QueueBacklog = 'queue_backlog';
    case Backup = 'backup';
    case PluginLifecycle = 'plugin_lifecycle';
    case Broadcast = 'broadcast';
    case Health = 'health';

    public function label(): string
    {
        $label = __('operations.alerts.types.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
