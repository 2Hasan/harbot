<?php

declare(strict_types=1);

namespace App\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

/**
 * Records audit entries (§8). Never stores secrets: keys that look like secrets are masked before saving.
 */
class AuditLogger
{
    /** Key fragments whose values are never written to the audit log. */
    private const SECRET_KEY_FRAGMENTS = ['password', 'token', 'secret', 'recovery', 'private_key', 'api_key', 'apikey'];

    /**
     * @param  array<array-key, mixed>  $changes  Before and after values, or any other details.
     */
    public function record(string $action, ?Model $target = null, array $changes = []): AuditLog
    {
        $request = app()->runningInConsole() ? null : Request::instance();

        $targetKey = $target?->getKey();

        return AuditLog::query()->create([
            'action' => $action,
            'target_type' => $target?->getMorphClass(),
            'target_id' => is_scalar($targetKey) ? (string) $targetKey : null,
            'changes' => $this->redact($changes),
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 512) : null,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->redact($value);

                continue;
            }

            foreach (self::SECRET_KEY_FRAGMENTS as $fragment) {
                if (str_contains(strtolower((string) $key), $fragment)) {
                    $values[$key] = '••••';

                    continue 2;
                }
            }
        }

        return $values;
    }
}
