<?php

namespace Plugins\Sharedkey;

use App\Models\Bot;
use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasSettings;
use App\Plugins\Contracts\ValidatesSettings;
use App\Plugins\PluginContext;
use RuntimeException;
use SergiX44\Nutgram\Nutgram;

/**
 * A required API key shared by every bot, a choice of region, and a note per bot. The key "refused" is turned down,
 * and the key "explode" makes the check throw with the key in its message.
 */
final class SharedkeyPlugin implements BotPlugin, HasSettings, ValidatesSettings
{
    public function commands(): array
    {
        return ['lookup' => 'يستخدم المفتاح المشترك'];
    }

    public function settings(): array
    {
        return [
            [
                'key' => 'api_key',
                'type' => 'text',
                'scope' => 'plugin',
                'label' => ['en' => 'API key', 'ar' => 'مفتاح الخدمة'],
                'required' => true,
                'secret' => true,
            ],
            [
                'key' => 'region',
                'type' => 'select',
                'scope' => 'plugin',
                'label' => ['en' => 'Region', 'ar' => 'المنطقة'],
                'options' => ['eu' => ['en' => 'Europe', 'ar' => 'أوروبا'], 'us' => 'USA'],
                'default' => 'eu',
            ],
            [
                'key' => 'note',
                'type' => 'textarea',
                'label' => 'ملاحظة',
                'default' => 'بدون ملاحظة',
            ],
        ];
    }

    public function validateSettings(array $values, ?Bot $bot): array
    {
        if (($values['api_key'] ?? null) === 'explode') {
            throw new RuntimeException('The service refused the key explode.');
        }

        return ($values['api_key'] ?? null) === 'refused' ? ['api_key' => 'رفضت الخدمة هذا المفتاح.'] : [];
    }

    public function register(Nutgram $bot, PluginContext $context): void
    {
        $bot->onCommand('lookup', function (Nutgram $bot, PluginContext $context): void {
            $key = $context->setting('api_key');

            $bot->sendMessage(is_string($key) ? 'key:'.strlen($key) : 'no key');
        });
    }
}
