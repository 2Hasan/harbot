<?php

use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// One webhook route for all bots (§3). Telegram cannot send a CSRF token, so the route opts out of it.
// The secret header is what authenticates the request.
Route::post('/telegram/{uuid}', TelegramWebhookController::class)
    ->whereUuid('uuid')
    ->name('telegram.webhook')
    ->withoutMiddleware(PreventRequestForgery::class);
