<?php

declare(strict_types=1);

use App\Exports\Exporter;
use App\Http\Controllers\TelegramWebhookController;
use App\Models\Export;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// The root address leads to the panel. The stock Laravel welcome page is not part of the design (§12).
Route::redirect('/', '/'.config()->string('panel.path'));

// A finished export can be downloaded by the signed-in owner only, and only until it expires (§9).
Route::get('/exports/{export}/download', function (Export $export) {
    abort_unless($export->isReady() && Storage::disk(Exporter::DISK)->exists((string) $export->file_path), 404);

    return Storage::disk(Exporter::DISK)->download(
        (string) $export->file_path,
        'harbot-export-'.$export->id.'.'.$export->format,
    );
})->middleware(['web', 'auth'])->name('exports.download');

// One webhook route for all bots (§3). Telegram cannot send a CSRF token, so the route opts out of it.
// The secret header is what authenticates the request.
Route::post('/telegram/{uuid}', TelegramWebhookController::class)
    ->whereUuid('uuid')
    ->name('telegram.webhook')
    ->withoutMiddleware(PreventRequestForgery::class);
