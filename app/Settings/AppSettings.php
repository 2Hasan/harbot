<?php

declare(strict_types=1);

namespace App\Settings;

use App\Audit\AuditLogger;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Key-value settings storage (§10). Secret values are encrypted with APP_KEY and never shown or logged in clear text.
 */
class AppSettings
{
    public function __construct(private AuditLogger $audit) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $row = DB::table('settings')->where('key', $key)->first();

        if ($row === null) {
            return $default;
        }

        $raw = $row->is_secret ? Crypt::decryptString((string) $row->value) : $row->value;

        return $raw === null ? $default : json_decode($raw, true);
    }

    public function set(string $key, mixed $value, bool $secret = false): void
    {
        $previous = $this->get($key);
        $encoded = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            [
                'value' => $secret ? Crypt::encryptString($encoded) : $encoded,
                'is_secret' => $secret,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        $this->audit->record('settings.changed', null, [
            'key' => $key,
            'before' => $secret ? '••••' : $previous,
            'after' => $secret ? '••••' : $value,
        ]);
    }
}
