<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessChatUpdates;
use App\Models\Bot;
use App\Telegram\Updates\ChatKey;
use App\Telegram\Updates\ChatUpdateQueue;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The one webhook route for all bots: POST /telegram/{uuid} (§3).
 *
 * It answers 200 right away and leaves the work to a queued job, so a slow plugin never makes
 * Telegram retry an update.
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, string $uuid, ChatUpdateQueue $queue): Response
    {
        // Trashed bots are included, so a deleted bot gets 200 instead of 404 and Telegram stops retrying.
        $bot = Bot::withTrashed()->where('uuid', $uuid)->first();

        if ($bot === null) {
            abort(404);
        }

        $secret = $request->header('X-Telegram-Bot-Api-Secret-Token');

        if (! is_string($secret) || ! hash_equals($bot->webhook_secret, $secret)) {
            abort(401);
        }

        if (! $bot->isActive()) {
            return response('', 200);
        }

        $update = $request->json()->all();
        $updateId = $update['update_id'] ?? null;

        if (! is_int($updateId)) {
            abort(400);
        }

        // Cache::add is atomic, so two copies of one update cannot both pass (§3).
        $seenKey = 'telegram:seen:'.$bot->id.':'.$updateId;

        $isNew = Cache::add(
            $seenKey,
            true,
            config()->integer('telegram.update_memory', 172800),
        );

        if (! $isNew) {
            return response('', 200);
        }

        $chatKey = ChatKey::fromUpdate($update);

        try {
            // The raw body is stored as sent, so the job never needs php://input.
            $queue->push($bot->id, $chatKey, $updateId, $request->getContent());

            ProcessChatUpdates::dispatch($bot->id, $chatKey);
        } catch (Throwable $e) {
            // Telegram sends the update again after an error. It must not look like a duplicate then.
            Cache::forget($seenKey);

            throw $e;
        }

        return response('', 200);
    }
}
