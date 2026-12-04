<?php

use App\Models\AuditLog;
use App\Settings\AppSettings;
use Illuminate\Support\Facades\DB;

it('stores and reads back plain values', function () {
    app(AppSettings::class)->set('general.welcome', ['ar' => 'مرحبا']);

    expect(app(AppSettings::class)->get('general.welcome'))->toBe(['ar' => 'مرحبا'])
        ->and(app(AppSettings::class)->get('missing.key', 'fallback'))->toBe('fallback');
});

it('encrypts secret values at rest and never audits them in clear text', function () {
    app(AppSettings::class)->set('sms.api_key', 'live-secret-value', secret: true);

    $raw = DB::table('settings')->where('key', 'sms.api_key')->value('value');

    expect($raw)->not->toContain('live-secret-value')
        ->and(app(AppSettings::class)->get('sms.api_key'))->toBe('live-secret-value');

    $audit = AuditLog::query()->where('action', 'settings.changed')->latest('id')->firstOrFail();

    expect(json_encode($audit->changes))->not->toContain('live-secret-value')
        ->and($audit->changes)->toMatchArray(['key' => 'sms.api_key']);
});
